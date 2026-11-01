<?php

namespace App\Services\Financeiro;

use App\Models\ContaFinanceira;
use App\Models\Fechamento;
use App\Models\FinanceiroConfiguracao;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FechamentoMensal
{
    public function __construct(private readonly LivroCaixa $livro) {}

    public function fechar(int $congregacaoId, string $competencia, User $usuario): Fechamento
    {
        $mes = CarbonImmutable::parse($competencia)->startOfMonth();
        $inicio = FinanceiroConfiguracao::atual()?->data_inicio;

        if ($inicio === null) {
            throw $this->erro('Defina a data de início do financeiro antes de fechar um mês.');
        }

        if ($mes->format('Y-m') >= now('America/Cuiaba')->format('Y-m')) {
            throw $this->erro('Só mês já encerrado pode ser fechado.');
        }

        $this->garantirAnterioresFechados($congregacaoId, $mes, CarbonImmutable::parse($inicio->toDateString())->startOfMonth());

        $fim = $mes->endOfMonth()->toDateString();
        $saldos = ContaFinanceira::query()->where('congregacao_id', $congregacaoId)->get()
            ->mapWithKeys(fn (ContaFinanceira $conta): array => [$conta->id => $this->livro->saldoDaConta($conta, $fim)])
            ->all();

        return DB::transaction(function () use ($congregacaoId, $mes, $saldos, $usuario): Fechamento {
            $fechamento = Fechamento::query()
                ->lockForUpdate()
                ->where('congregacao_id', $congregacaoId)
                ->whereDate('competencia', $mes->toDateString())
                ->first() ?? new Fechamento(['congregacao_id' => $congregacaoId, 'competencia' => $mes->toDateString()]);

            if ($fechamento->fechado_em !== null) {
                throw $this->erro('Este mês já está fechado.');
            }

            $fechamento->fill(['saldo_final' => $saldos, 'fechado_por' => $usuario->id, 'fechado_em' => now()])->save();

            return $fechamento;
        });
    }

    /** So o ultimo mes fechado reabre: abrir um do meio deixaria o seguinte com saldo velho. */
    public function reabrir(Fechamento $fechamento, string $motivo, User $usuario): void
    {
        if ($fechamento->fechado_em === null) {
            throw $this->erro('Este mês não está fechado.');
        }

        $temPosterior = Fechamento::query()
            ->fechados()
            ->where('congregacao_id', $fechamento->congregacao_id)
            ->whereDate('competencia', '>', $fechamento->competencia->toDateString())
            ->exists();

        if ($temPosterior) {
            throw $this->erro('Reabra antes o mês mais recente.');
        }

        $fechamento->update([
            'fechado_em' => null,
            'reaberto_por' => $usuario->id,
            'reaberto_em' => now(),
            'motivo_reabertura' => $motivo,
        ]);
    }

    private function garantirAnterioresFechados(int $congregacaoId, CarbonImmutable $mes, CarbonImmutable $inicio): void
    {
        $fechados = Fechamento::query()->fechados()->where('congregacao_id', $congregacaoId)->pluck('competencia')
            ->map(fn ($data): string => $data->format('Y-m'))
            ->flip();

        for ($anterior = $inicio; $anterior->lt($mes); $anterior = $anterior->addMonth()) {
            if (! $fechados->has($anterior->format('Y-m'))) {
                throw $this->erro("Feche antes o mês {$anterior->format('m/Y')}.");
            }
        }
    }

    private function erro(string $mensagem): ValidationException
    {
        return ValidationException::withMessages(['competencia' => $mensagem]);
    }
}
