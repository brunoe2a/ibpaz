<?php

namespace App\Services\Financeiro;

use App\Models\Bem;
use App\Models\ContaFinanceira;
use App\Models\ContaPagar;
use App\Models\Contribuicao;
use App\Models\ExtratoLinha;
use App\Models\Fechamento;
use App\Models\FinanceiroConfiguracao;
use App\Models\Fundo;
use App\Models\Lancamento;
use App\Models\User;
use App\Notifications\AvisoDoSistema;
use App\Services\Patrimonio\CadastroDeBens;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Toda escrita no livro passa por aqui. Lancamento feito por fora pularia a regra do
 * mes fechado, e a garantia dela e o motivo de existir um fechamento.
 */
class LivroCaixa
{
    /**
     * @param  array<string, mixed>  $dados
     */
    public function registrar(array $dados, ?User $autor, bool $confirmouFundo = false): Lancamento
    {
        $data = (string) $dados['data_competencia'];

        $this->garantirAberto((int) $dados['congregacao_id'], $data);
        $this->garantirDepoisDoInicio($data);

        return DB::transaction(function () use ($dados, $autor, $confirmouFundo): Lancamento {
            $status = $dados['status'] ?? Lancamento::REALIZADO;

            if ($status === Lancamento::REALIZADO) {
                $this->conferirFundo($dados, $confirmouFundo);
                $dados['data_pagamento'] ??= $dados['data_competencia'];
            }

            return Lancamento::create([...$dados, 'status' => $status, 'registrado_por' => $autor?->id]);
        });
    }

    public function baixar(Lancamento $lancamento, string $dataPagamento, User $autor, bool $confirmouFundo = false): void
    {
        $this->garantirAberto($lancamento->congregacao_id, $lancamento->data_competencia->toDateString());

        if ($lancamento->status !== Lancamento::PREVISTO) {
            throw ValidationException::withMessages(['status' => 'Só lançamento previsto pode ser baixado.']);
        }

        DB::transaction(function () use ($lancamento, $dataPagamento, $confirmouFundo): void {
            $this->conferirFundo($lancamento->only(['tipo', 'valor', 'fundo_id']), $confirmouFundo);
            $lancamento->update(['status' => Lancamento::REALIZADO, 'data_pagamento' => $dataPagamento]);
        });
    }

    /**
     * Nada se apaga: entra o lancamento contrario. Vindo de mes fechado, o contrario cai
     * no mes aberto. Transferencia estorna as duas pontas.
     */
    public function estornar(Lancamento $lancamento, ?User $autor): void
    {
        $conciliado = ExtratoLinha::query()
            ->where('status', ExtratoLinha::CONCILIADO)
            ->where('lancamento_id', $lancamento->id)
            ->exists();

        if ($conciliado) {
            throw ValidationException::withMessages(['status' => 'Desfaça a conciliação antes de estornar.']);
        }

        DB::transaction(function () use ($lancamento, $autor): void {
            $pontas = $lancamento->transferencia_id === null
                ? collect([$lancamento])
                : Lancamento::query()->where('transferencia_id', $lancamento->transferencia_id)->whereNull('estorno_de_id')->lockForUpdate()->get();

            $novaTransferencia = $lancamento->transferencia_id === null ? null : (string) Str::uuid();

            foreach ($pontas as $ponta) {
                $atual = Lancamento::query()->lockForUpdate()->findOrFail($ponta->id);

                if ($atual->status !== Lancamento::REALIZADO || $atual->estorno_de_id !== null) {
                    throw ValidationException::withMessages(['status' => 'Só lançamento realizado pode ser estornado.']);
                }

                $this->gravarContrario($atual, $novaTransferencia, $autor);
            }

            Contribuicao::query()->where('lancamento_id', $lancamento->id)->update(['estornada_em' => now()]);

            ContaPagar::query()->where('lancamento_id', $lancamento->id)->get()
                ->each(fn (ContaPagar $conta) => $conta->update([
                    'status' => ContaPagar::APROVADA,
                    'pago_em' => null,
                    'conta_id' => null,
                    'lancamento_id' => null,
                ]));
        });

        $this->avisarPatrimonio($lancamento);
    }

    /** O bem fica: estorno muda o dinheiro, nao o que esta na sala. */
    private function avisarPatrimonio(Lancamento $lancamento): void
    {
        $bens = Bem::query()->where('lancamento_id', $lancamento->id)->pluck('plaqueta');

        if ($bens->isEmpty()) {
            return;
        }

        Notification::send(
            CadastroDeBens::equipe($lancamento->congregacao_id),
            new AvisoDoSistema('Compra estornada', "O lançamento dos bens {$bens->join(', ')} foi estornado. Os bens continuam cadastrados.", route('patrimonio.index')),
        );
    }

    /**
     * Duas linhas sem plano de contas: dinheiro que mudou de lugar nao e receita nem despesa.
     *
     * @param  array{origem_id: int, destino_id: int, valor: mixed, data: string, descricao?: string|null}  $dados
     */
    public function transferir(array $dados, User $autor): string
    {
        $origem = ContaFinanceira::query()->findOrFail($dados['origem_id']);
        $destino = ContaFinanceira::query()->findOrFail($dados['destino_id']);

        $this->garantirAberto($origem->congregacao_id, $dados['data']);
        $this->garantirAberto($destino->congregacao_id, $dados['data']);
        $this->garantirDepoisDoInicio($dados['data']);

        $id = (string) Str::uuid();
        $descricao = trim((string) ($dados['descricao'] ?? '')) ?: "Transferência: {$origem->nome} para {$destino->nome}";

        DB::transaction(function () use ($origem, $destino, $dados, $id, $descricao, $autor): void {
            foreach ([[$origem, 'saida'], [$destino, 'entrada']] as [$conta, $tipo]) {
                Lancamento::create([
                    'congregacao_id' => $conta->congregacao_id,
                    'conta_id' => $conta->id,
                    'tipo' => $tipo,
                    'valor' => $dados['valor'],
                    'data_competencia' => $dados['data'],
                    'data_pagamento' => $dados['data'],
                    'status' => Lancamento::REALIZADO,
                    'descricao' => $descricao,
                    'transferencia_id' => $id,
                    'registrado_por' => $autor->id,
                ]);
            }
        });

        return $id;
    }

    public function saldoDaConta(ContaFinanceira $conta, ?string $ate = null): string
    {
        $inicial = (int) round((float) $conta->saldo_inicial * 100);

        $movimento = Lancamento::saldoEmCentavos(
            Lancamento::query()->efetivos()->where('conta_id', $conta->id)
                ->when($ate !== null, fn ($q) => $q->where('data_competencia', '<=', $ate)),
        );

        return $this->reais($inicial + $movimento);
    }

    public function saldoDoFundo(Fundo $fundo): string
    {
        $inicial = (int) round((float) $fundo->saldo_inicial * 100);

        return $this->reais($inicial + Lancamento::saldoEmCentavos(Lancamento::query()->efetivos()->where('fundo_id', $fundo->id)));
    }

    public function mesFechado(int $congregacaoId, string $data): bool
    {
        return Fechamento::query()
            ->fechados()
            ->where('congregacao_id', $congregacaoId)
            ->whereDate('competencia', CarbonImmutable::parse($data)->startOfMonth()->toDateString())
            ->exists();
    }

    /** A data pedida, ou hoje se ela caiu em mes fechado. */
    public function competenciaAberta(int $congregacaoId, string $data): string
    {
        return $this->mesFechado($congregacaoId, $data) ? now('America/Cuiaba')->toDateString() : $data;
    }

    private function gravarContrario(Lancamento $original, ?string $transferencia, ?User $autor): void
    {
        $hoje = now('America/Cuiaba')->toDateString();
        $competencia = $this->competenciaAberta($original->congregacao_id, $original->data_competencia->toDateString());

        Lancamento::create([
            ...$original->only(['congregacao_id', 'conta_id', 'plano_conta_id', 'fundo_id', 'departamento_id', 'valor', 'forma', 'origem_type', 'origem_id']),
            'tipo' => $original->tipo === 'entrada' ? 'saida' : 'entrada',
            'data_competencia' => $competencia,
            'data_pagamento' => $hoje,
            'status' => Lancamento::REALIZADO,
            'descricao' => 'Estorno: '.Str::limit($original->descricao, 240),
            'estorno_de_id' => $original->id,
            'transferencia_id' => $transferencia,
            'registrado_por' => $autor?->id,
        ]);

        $original->update(['status' => Lancamento::ESTORNADO]);
    }

    private function garantirAberto(int $congregacaoId, string $data): void
    {
        if ($this->mesFechado($congregacaoId, $data)) {
            throw ValidationException::withMessages(['data_competencia' => 'Este mês está fechado.']);
        }
    }

    private function garantirDepoisDoInicio(string $data): void
    {
        $inicio = FinanceiroConfiguracao::atual()?->data_inicio;

        if ($inicio !== null && $data < $inicio->toDateString()) {
            throw ValidationException::withMessages([
                'data_competencia' => 'Esta data é anterior ao início do financeiro: o saldo inicial já a contém.',
            ]);
        }
    }

    /** @param array<string, mixed> $dados */
    private function conferirFundo(array $dados, bool $confirmou): void
    {
        if (($dados['tipo'] ?? null) !== 'saida' || empty($dados['fundo_id'])) {
            return;
        }

        /** @var Fundo $fundo */
        $fundo = Fundo::query()->lockForUpdate()->findOrFail($dados['fundo_id']);

        if ((float) $this->saldoDoFundo($fundo) >= (float) $dados['valor']) {
            return;
        }

        if (! $confirmou) {
            throw ValidationException::withMessages([
                'confirmar_fundo' => "A saída passa do saldo do fundo {$fundo->nome}. Confirme para registrar mesmo assim.",
            ]);
        }

        activity('fundo')
            ->performedOn($fundo)
            ->withProperties(['valor' => $dados['valor']])
            ->log('Saída acima do saldo do fundo confirmada');
    }

    private function reais(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }
}
