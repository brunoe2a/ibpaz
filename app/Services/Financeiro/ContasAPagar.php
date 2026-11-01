<?php

namespace App\Services\Financeiro;

use App\Models\ContaPagar;
use App\Models\FinanceiroConfiguracao;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContasAPagar
{
    private const ALCADA_PADRAO = '1000.00';

    public function __construct(private readonly LivroCaixa $livro) {}

    /**
     * A diferenca de centavos da divisao vai na ultima parcela.
     *
     * @param  array<string, mixed>  $dados
     * @return list<ContaPagar>
     */
    public function criar(array $dados, int $parcelas, bool $recorrente, User $autor): array
    {
        $total = (int) round((float) $dados['valor'] * 100);
        $parte = (int) floor($total / $parcelas);
        $alcadaOk = $this->dentroDaAlcada($dados['valor']);
        $grupo = $parcelas > 1 ? (string) Str::uuid() : null;
        $vencimento = CarbonImmutable::parse($dados['vencimento']);
        $competencia = CarbonImmutable::parse($dados['competencia'] ?? $dados['vencimento']);

        return DB::transaction(function () use ($dados, $parcelas, $recorrente, $autor, $total, $parte, $alcadaOk, $grupo, $vencimento, $competencia): array {
            $criadas = [];

            for ($n = 1; $n <= $parcelas; $n++) {
                $centavos = $n === $parcelas ? $total - $parte * ($parcelas - 1) : $parte;
                $sufixo = $parcelas > 1 ? " ({$n}/{$parcelas})" : '';

                $criadas[] = ContaPagar::create([
                    ...$dados,
                    ...$this->aprovacaoAutomatica($alcadaOk),
                    'descricao' => $dados['descricao'].$sufixo,
                    'valor' => number_format($centavos / 100, 2, '.', ''),
                    'vencimento' => $vencimento->addMonthsNoOverflow($n - 1)->toDateString(),
                    'competencia' => $competencia->addMonthsNoOverflow($n - 1)->toDateString(),
                    'parcela' => $n,
                    'total_parcelas' => $parcelas,
                    'grupo_id' => $grupo,
                    'serie_id' => $recorrente && $parcelas === 1 ? (string) Str::uuid() : null,
                    'criado_por' => $autor->id,
                ]);
            }

            return $criadas;
        });
    }

    /** Acima da alcada, quem cadastrou nao aprova. Parcelas aprovam juntas. */
    public function aprovar(ContaPagar $conta, User $usuario): void
    {
        if ($conta->status !== ContaPagar::ABERTA) {
            throw $this->erro('Só conta aberta pode ser aprovada.');
        }

        if ($conta->criado_por === $usuario->id) {
            throw $this->erro('Quem cadastrou esta conta não pode aprová-la.');
        }

        ContaPagar::query()
            ->when($conta->grupo_id !== null, fn ($q) => $q->where('grupo_id', $conta->grupo_id), fn ($q) => $q->whereKey($conta->id))
            ->where('status', ContaPagar::ABERTA)
            ->get()
            ->each(fn (ContaPagar $aberta) => $aberta->update([
                'status' => ContaPagar::APROVADA,
                'aprovado_por' => $usuario->id,
                'aprovado_em' => now(),
            ]));
    }

    /** @param array{conta_id: int, data_pagamento: string, forma?: string|null} $dados */
    public function baixar(ContaPagar $conta, array $dados, User $usuario, bool $confirmouFundo = false): void
    {
        DB::transaction(function () use ($conta, $dados, $usuario, $confirmouFundo): void {
            $atual = ContaPagar::query()->lockForUpdate()->whereKey($conta->id)->sole();

            if ($atual->status !== ContaPagar::APROVADA) {
                throw $this->erro('Só conta aprovada pode ser baixada.');
            }

            $lancamento = $this->livro->registrar([
                'congregacao_id' => $atual->congregacao_id,
                'conta_id' => $dados['conta_id'],
                'plano_conta_id' => $atual->plano_conta_id,
                'fundo_id' => $atual->fundo_id,
                'departamento_id' => $atual->departamento_id,
                'tipo' => 'saida',
                'valor' => $atual->valor,
                'data_competencia' => $atual->competencia->toDateString(),
                'data_pagamento' => $dados['data_pagamento'],
                'forma' => $dados['forma'] ?? null,
                'descricao' => $atual->descricao,
                'origem_type' => $atual->getMorphClass(),
                'origem_id' => $atual->id,
            ], $usuario, $confirmouFundo);

            $atual->update([
                'status' => ContaPagar::PAGA,
                'pago_em' => $dados['data_pagamento'],
                'conta_id' => $dados['conta_id'],
                'lancamento_id' => $lancamento->id,
            ]);

            $this->gerarProxima($atual, $usuario);
        });
    }

    public function cancelar(ContaPagar $conta, string $motivo): void
    {
        if (! in_array($conta->status, [ContaPagar::ABERTA, ContaPagar::APROVADA], true)) {
            throw $this->erro('Conta paga se desfaz estornando o lançamento.');
        }

        $conta->update(['status' => ContaPagar::CANCELADA, 'motivo_cancelamento' => $motivo]);
    }

    /** Pagar duas vezes a mesma serie, com estorno no meio, nao cria duas proximas. */
    private function gerarProxima(ContaPagar $conta, User $autor): void
    {
        if ($conta->serie_id === null) {
            return;
        }

        $vencimento = CarbonImmutable::parse($conta->vencimento->toDateString())->addMonthNoOverflow();

        $existe = ContaPagar::query()
            ->where('serie_id', $conta->serie_id)
            ->whereDate('vencimento', $vencimento->toDateString())
            ->exists();

        if ($existe) {
            return;
        }

        ContaPagar::create([
            ...$conta->only(['congregacao_id', 'fornecedor_id', 'descricao', 'plano_conta_id', 'fundo_id', 'departamento_id', 'valor', 'serie_id']),
            ...$this->aprovacaoAutomatica($this->dentroDaAlcada($conta->valor)),
            'vencimento' => $vencimento->toDateString(),
            'competencia' => CarbonImmutable::parse($conta->competencia->toDateString())->addMonthNoOverflow()->toDateString(),
            'criado_por' => $autor->id,
        ]);
    }

    private function dentroDaAlcada(mixed $valor): bool
    {
        $alcada = FinanceiroConfiguracao::atual()->alcada_aprovacao ?? self::ALCADA_PADRAO;

        return (float) $valor <= (float) $alcada;
    }

    /** @return array<string, mixed> */
    private function aprovacaoAutomatica(bool $dentro): array
    {
        return $dentro
            ? ['status' => ContaPagar::APROVADA, 'aprovado_em' => now()]
            : ['status' => ContaPagar::ABERTA];
    }

    private function erro(string $mensagem): ValidationException
    {
        return ValidationException::withMessages(['status' => $mensagem]);
    }
}
