<?php

namespace App\Services\Financeiro;

use App\Models\ContaFinanceira;
use App\Models\ExtratoLinha;
use App\Models\Lancamento;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Sugere e nao decide: toda conciliacao passa por uma pessoa. */
class ConciliarExtrato
{
    private const JANELA_DE_DIAS = 3;

    public function __construct(private readonly LivroCaixa $livro) {}

    /** @return Collection<int, Lancamento> */
    public function candidatos(ExtratoLinha $linha): Collection
    {
        $data = CarbonImmutable::parse($linha->data->toDateString());

        return $this->disponiveis($linha->conta_id)
            ->where('tipo', (float) $linha->valor < 0 ? 'saida' : 'entrada')
            ->where('valor', abs((float) $linha->valor))
            ->whereBetween('data_pagamento', [
                $data->subDays(self::JANELA_DE_DIAS)->toDateString(),
                $data->addDays(self::JANELA_DE_DIAS)->toDateString(),
            ])
            ->orderBy('data_pagamento')
            ->limit(5)
            ->get();
    }

    public function conciliar(ExtratoLinha $linha, Lancamento $lancamento): void
    {
        DB::transaction(function () use ($linha, $lancamento): void {
            $atual = ExtratoLinha::query()->lockForUpdate()->whereKey($linha->id)->sole();

            if ($atual->status !== ExtratoLinha::PENDENTE) {
                throw $this->erro('Esta linha já foi tratada.');
            }

            $valido = $this->disponiveis($atual->conta_id)->whereKey($lancamento->id)
                ->where('tipo', (float) $atual->valor < 0 ? 'saida' : 'entrada')
                ->where('valor', abs((float) $atual->valor))
                ->exists();

            if (! $valido) {
                throw $this->erro('O lançamento não bate com a linha, ou já está conciliado.');
            }

            $atual->update(['status' => ExtratoLinha::CONCILIADO, 'lancamento_id' => $lancamento->id, 'conciliado_em' => now()]);
        });
    }

    public function desconciliar(ExtratoLinha $linha): void
    {
        $linha->update(['status' => ExtratoLinha::PENDENTE, 'lancamento_id' => null, 'conciliado_em' => null, 'motivo_ignorado' => null]);
    }

    public function ignorar(ExtratoLinha $linha, string $motivo): void
    {
        if ($linha->status !== ExtratoLinha::PENDENTE) {
            throw $this->erro('Esta linha já foi tratada.');
        }

        $linha->update(['status' => ExtratoLinha::IGNORADO, 'motivo_ignorado' => $motivo]);
    }

    /** Tarifa bancaria e parecidos: o banco sabe antes da tesouraria. */
    public function criarLancamento(ExtratoLinha $linha, int $planoId, User $usuario): void
    {
        if ($linha->status !== ExtratoLinha::PENDENTE) {
            throw $this->erro('Esta linha já foi tratada.');
        }

        DB::transaction(function () use ($linha, $planoId, $usuario): void {
            $conta = ContaFinanceira::query()->whereKey($linha->conta_id)->sole();

            $lancamento = $this->livro->registrar([
                'congregacao_id' => $conta->congregacao_id,
                'conta_id' => $conta->id,
                'plano_conta_id' => $planoId,
                'tipo' => (float) $linha->valor < 0 ? 'saida' : 'entrada',
                'valor' => abs((float) $linha->valor),
                'data_competencia' => $linha->data->toDateString(),
                'descricao' => $linha->descricao,
                'documento' => mb_substr($linha->documento, 0, 60),
            ], $usuario, confirmouFundo: true);

            $linha->update(['status' => ExtratoLinha::CONCILIADO, 'lancamento_id' => $lancamento->id, 'conciliado_em' => now()]);
        });
    }

    /** @return array{pendentes: int, conciliadas: int, ignoradas: int} */
    public function resumo(ContaFinanceira $conta): array
    {
        $contagem = ExtratoLinha::query()->where('conta_id', $conta->id)
            ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return [
            'pendentes' => (int) ($contagem[ExtratoLinha::PENDENTE] ?? 0),
            'conciliadas' => (int) ($contagem[ExtratoLinha::CONCILIADO] ?? 0),
            'ignoradas' => (int) ($contagem[ExtratoLinha::IGNORADO] ?? 0),
        ];
    }

    /** @return Builder<Lancamento> */
    private function disponiveis(int $contaId): Builder
    {
        return Lancamento::query()
            ->efetivos()
            ->where('conta_id', $contaId)
            ->whereNotIn('id', ExtratoLinha::query()->whereNotNull('lancamento_id')->select('lancamento_id'));
    }

    private function erro(string $mensagem): ValidationException
    {
        return ValidationException::withMessages(['linha' => $mensagem]);
    }
}
