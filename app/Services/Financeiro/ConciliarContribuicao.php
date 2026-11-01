<?php

namespace App\Services\Financeiro;

use App\Enums\FormaFinanceira;
use App\Mail\ReciboDeContribuicaoEmail;
use App\Models\ContaFinanceira;
use App\Models\Contribuicao;
use App\Models\ContribuicaoConfiguracao;
use App\Models\ContribuicaoPagamento;
use App\Models\ContribuicaoTipo;
use App\Models\FinanceiroConfiguracao;
use App\Models\Lancamento;
use App\Models\User;
use App\Notifications\AvisoDoSistema;
use App\Support\Permissoes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * O estado sai sempre da API, nunca do corpo do webhook. A trava faz o segundo aviso
 * esperar e ler o que o primeiro gravou, entao repetir nao duplica.
 *
 * Dinheiro que nao encaixa nao se resolve sozinho: fica com `conferir` e a tesouraria
 * e avisada, como nas inscricoes de evento.
 */
class ConciliarContribuicao
{
    public function __construct(private readonly LivroCaixa $livro) {}

    /** @param array<string, mixed> $ordem resposta da API */
    public function aplicar(array $ordem, string $ordemId, int $pagamentoId): void
    {
        $avisar = false;

        $confirmado = DB::transaction(function () use ($ordem, $ordemId, $pagamentoId, &$avisar): ?ContribuicaoPagamento {
            $pagamento = ContribuicaoPagamento::query()->lockForUpdate()->find($pagamentoId);

            if ($pagamento === null || ($pagamento->gateway_id !== null && $pagamento->gateway_id !== $ordemId)) {
                return null;
            }

            $status = (string) ($ordem['status'] ?? '');
            $detalhe = (string) ($ordem['status_detail'] ?? '');

            if ($status === 'processed' && $detalhe === 'accredited') {
                return $this->confirmar($pagamento, $ordem, $avisar);
            }

            match (true) {
                $status === 'refunded' => $this->estornar($pagamento, $avisar),
                $status === 'charged_back', $detalhe === 'partially_refunded' => $this->marcarParaConferir($pagamento, $avisar),
                $status === 'failed' => $this->recusar($pagamento),
                $status === 'canceled' => $this->fechar($pagamento, ContribuicaoPagamento::CANCELADO),
                default => null,
            };

            return null;
        });

        if ($avisar) {
            $this->avisarTesouraria();
        }

        if ($confirmado?->email !== null) {
            Mail::to($confirmado->email)->queue(new ReciboDeContribuicaoEmail($confirmado));
        }
    }

    public function fechar(ContribuicaoPagamento $pagamento, string $status): void
    {
        if ($pagamento->status === ContribuicaoPagamento::AGUARDANDO) {
            $pagamento->update(['status' => $status]);
        }
    }

    /** A pessoa da tesouraria decidiu que o dinheiro vale como contribuicao. */
    public function lancarConferido(ContribuicaoPagamento $pagamento): bool
    {
        if ($pagamento->status !== ContribuicaoPagamento::APROVADO || $pagamento->contribuicao_id !== null) {
            return false;
        }

        return DB::transaction(fn (): bool => $this->gerarContribuicao($pagamento));
    }

    /** @param array<string, mixed> $ordem */
    private function confirmar(ContribuicaoPagamento $pagamento, array $ordem, bool &$avisar): ?ContribuicaoPagamento
    {
        if (in_array($pagamento->status, [ContribuicaoPagamento::APROVADO, ContribuicaoPagamento::ESTORNADO], true)) {
            return null;
        }

        $pago = (int) round((float) ($ordem['total_paid_amount'] ?? 0) * 100);
        $esperado = (int) round((float) $pagamento->valor * 100);
        $normal = $pagamento->status === ContribuicaoPagamento::AGUARDANDO && $pago === $esperado;

        $pagamento->update(['status' => ContribuicaoPagamento::APROVADO, 'pago_em' => now()]);

        if (! $normal || ! $this->gerarContribuicao($pagamento)) {
            $this->marcarParaConferir($pagamento, $avisar);

            return null;
        }

        return $pagamento->fresh();
    }

    private function gerarContribuicao(ContribuicaoPagamento $pagamento): bool
    {
        $conta = $this->contaDoGateway($pagamento->congregacao_id);

        if ($conta === null) {
            return false;
        }

        /** @var ContribuicaoTipo $tipo */
        $tipo = ContribuicaoTipo::query()->whereKey($pagamento->tipo_id)->sole();
        $data = now('America/Cuiaba')->toDateString();
        $forma = $pagamento->metodo === 'pix' ? FormaFinanceira::Pix : FormaFinanceira::Online;

        $contribuicao = Contribuicao::create([
            'congregacao_id' => $pagamento->congregacao_id,
            'membro_id' => $pagamento->membro_id,
            'visitante_id' => $pagamento->visitante_id,
            'tipo_id' => $tipo->id,
            'valor' => $pagamento->valor,
            'data' => $data,
            'forma' => $forma->value,
            'origem' => 'online',
        ]);

        try {
            $lancamento = $this->livro->registrar([
                'congregacao_id' => $pagamento->congregacao_id,
                'conta_id' => $conta->id,
                'plano_conta_id' => $tipo->plano_conta_id,
                'fundo_id' => $tipo->fundo_id,
                'tipo' => 'entrada',
                'valor' => $pagamento->valor,
                'data_competencia' => $this->livro->competenciaAberta($pagamento->congregacao_id, $data),
                'forma' => $forma->value,
                'descricao' => "{$tipo->nome} online",
                'origem_type' => $contribuicao->getMorphClass(),
                'origem_id' => $contribuicao->id,
            ], null);
        } catch (ValidationException) {
            $contribuicao->delete();

            return false;
        }

        $contribuicao->update(['lancamento_id' => $lancamento->id]);
        $pagamento->update(['contribuicao_id' => $contribuicao->id, 'conferir' => false]);

        return true;
    }

    private function contaDoGateway(int $congregacaoId): ?ContaFinanceira
    {
        $padroes = FinanceiroConfiguracao::atual()->contas_padrao ?? [];
        $id = $padroes[$congregacaoId]['online'] ?? null;
        $contas = ContaFinanceira::query()->where('congregacao_id', $congregacaoId)->where('ativa', true);

        return (clone $contas)->whereKey($id ?? 0)->first()
            ?? (clone $contas)->where('nome', 'like', '%Mercado Pago%')->first()
            ?? (clone $contas)->where('tipo', 'digital')->first();
    }

    private function estornar(ContribuicaoPagamento $pagamento, bool &$avisar): void
    {
        if ($pagamento->status !== ContribuicaoPagamento::APROVADO) {
            return;
        }

        $lancamento = $pagamento->contribuicao_id === null
            ? null
            : Lancamento::query()->where('id', $pagamento->contribuicao?->lancamento_id)->first();

        try {
            if ($lancamento !== null && $lancamento->status === Lancamento::REALIZADO) {
                $this->livro->estornar($lancamento, null);
            }
        } catch (ValidationException) {
            // Conciliado no extrato: desfazer isso e decisao de uma pessoa.
            $this->marcarParaConferir($pagamento, $avisar);

            return;
        }

        $pagamento->update(['status' => ContribuicaoPagamento::ESTORNADO]);
    }

    private function marcarParaConferir(ContribuicaoPagamento $pagamento, bool &$avisar): void
    {
        if (! $pagamento->conferir) {
            $pagamento->update(['conferir' => true]);
            $avisar = true;
        }
    }

    private function recusar(ContribuicaoPagamento $pagamento): void
    {
        if ($pagamento->status !== ContribuicaoPagamento::AGUARDANDO) {
            return;
        }

        $pagamento->update(['status' => ContribuicaoPagamento::RECUSADO]);
        $this->contarRecusa();
    }

    /** Muitas recusas na mesma hora costumam ser robo testando cartao. Avisa uma vez. */
    private function contarRecusa(): void
    {
        $chave = 'contribuicao-recusas:'.now()->format('YmdH');
        Cache::add($chave, 0, 7200);
        $recusas = (int) Cache::increment($chave);

        if ($recusas !== ContribuicaoConfiguracao::atual()->recusas_por_hora + 1) {
            return;
        }

        Notification::send(
            User::role(Permissoes::PAPEL_ADMINISTRADOR)->where('ativo', true)->get(),
            new AvisoDoSistema(
                'Muitas recusas de cartão',
                "Mais de {$recusas} recusas na última hora em contribuição online. Se parecer robô, desligue o cartão público.",
                route('financeiro.contribuicoes-online.index'),
            ),
        );
    }

    private function avisarTesouraria(): void
    {
        Notification::send(
            User::permission('contribuicoes.visualizar')->where('ativo', true)->get(),
            new AvisoDoSistema(
                'Pagamento online para conferir',
                'Um pagamento precisa da decisão da tesouraria.',
                route('financeiro.contribuicoes-online.index'),
            ),
        );
    }
}
