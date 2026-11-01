<?php

namespace App\Services\Financeiro;

use App\Models\ContaFinanceira;
use App\Models\Contribuicao;
use App\Models\ContribuicaoTipo;
use App\Models\Fundo;
use App\Models\Lancamento;
use App\Models\PlanoConta;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Receita e despesa vem do plano de contas. Transferencia nao tem plano, entao fica de
 * fora sem nenhum filtro especial, e estorno abate da conta em que nasceu.
 */
class RelatorioFinanceiro
{
    public function __construct(private readonly LivroCaixa $livro) {}

    /** @return array{receitas: float, despesas: float, resultado: float} */
    public function resultado(?int $congregacaoId, string $inicio, string $fim): array
    {
        $receitas = $this->totalDoTipo('receita', $congregacaoId, $inicio, $fim);
        $despesas = -$this->totalDoTipo('despesa', $congregacaoId, $inicio, $fim);

        return ['receitas' => $receitas / 100.0, 'despesas' => $despesas / 100.0, 'resultado' => ($receitas - $despesas) / 100.0];
    }

    /** @return array{rotulos: list<string>, receitas: list<float>, despesas: list<float>} */
    public function dozeMeses(?int $congregacaoId): array
    {
        $serie = ['rotulos' => [], 'receitas' => [], 'despesas' => []];
        $mes = now('America/Cuiaba')->toImmutable()->startOfMonth()->subMonths(11);

        for ($i = 0; $i < 12; $i++, $mes = $mes->addMonth()) {
            $total = $this->resultado($congregacaoId, $mes->toDateString(), $mes->endOfMonth()->toDateString());
            $serie['rotulos'][] = $mes->format('m/y');
            $serie['receitas'][] = $total['receitas'];
            $serie['despesas'][] = $total['despesas'];
        }

        return $serie;
    }

    /** @return list<array{id: int, nome: string, congregacao: string|null, saldo: string}> */
    public function saldosPorConta(?int $congregacaoId): array
    {
        return array_values(ContaFinanceira::query()
            ->where('ativa', true)
            ->when($congregacaoId !== null, fn (Builder $q) => $q->where('congregacao_id', $congregacaoId))
            ->with('congregacao:id,nome')
            ->orderBy('nome')
            ->get()
            ->map(fn (ContaFinanceira $conta): array => [
                'id' => $conta->id,
                'nome' => $conta->nome,
                'congregacao' => $conta->congregacao?->nome,
                'saldo' => $this->livro->saldoDaConta($conta),
            ])
            ->all());
    }

    /** @return list<array{id: int, nome: string, saldo: string}> */
    public function saldosPorFundo(): array
    {
        return array_values(Fundo::query()->where('ativo', true)->orderBy('nome')->get()
            ->map(fn (Fundo $fundo): array => ['id' => $fundo->id, 'nome' => $fundo->nome, 'saldo' => $this->livro->saldoDoFundo($fundo)])
            ->all());
    }

    /**
     * Totais por tipo, para quem nao ve contribuicao individual. Nunca agrupar por pessoa.
     *
     * @return list<array{tipo: string, mes: float, ano: float}>
     */
    public function contribuicoesPorTipo(?int $congregacaoId): array
    {
        $hoje = now('America/Cuiaba');
        $base = fn (string $inicio): Builder => Contribuicao::query()
            ->validas()
            ->when($congregacaoId !== null, fn (Builder $q) => $q->where('congregacao_id', $congregacaoId))
            ->where('data', '>=', $inicio)
            ->where('data', '<=', $hoje->toDateString());

        return array_values(ContribuicaoTipo::query()->orderBy('nome')->get()
            ->map(fn (ContribuicaoTipo $tipo): array => [
                'tipo' => $tipo->nome,
                'mes' => $this->somar($base($hoje->copy()->startOfMonth()->toDateString())->where('tipo_id', $tipo->id)),
                'ano' => $this->somar($base($hoje->copy()->startOfYear()->toDateString())->where('tipo_id', $tipo->id)),
            ])
            ->all());
    }

    /**
     * Uma linha por conta do plano com movimento na competencia.
     *
     * @return array{linhas: list<array{codigo: string, nome: string, tipo: string, total: float}>, resultado: array{receitas: float, despesas: float, resultado: float}}
     */
    public function balancete(int $congregacaoId, CarbonImmutable $mes): array
    {
        $inicio = $mes->startOfMonth()->toDateString();
        $fim = $mes->endOfMonth()->toDateString();
        $linhas = [];

        foreach (PlanoConta::query()->where('aceita_lancamento', true)->orderBy('codigo')->get() as $plano) {
            $centavos = Lancamento::saldoEmCentavos($this->efetivos($congregacaoId, $inicio, $fim)->where('plano_conta_id', $plano->id));

            if ($centavos !== 0) {
                $linhas[] = [
                    'codigo' => $plano->codigo,
                    'nome' => $plano->nome,
                    'tipo' => $plano->tipo,
                    'total' => abs($centavos) / 100,
                ];
            }
        }

        return ['linhas' => $linhas, 'resultado' => $this->resultado($congregacaoId, $inicio, $fim)];
    }

    /**
     * Realizado por plano e departamento, em centavos, ja com o sinal do tipo do plano:
     * despesa vem positiva. Transferencia nao tem plano e nem entra.
     *
     * @return list<array{plano_conta_id: int, departamento_id: int|null, centavos: int}>
     */
    public function realizadoAgrupado(?int $congregacaoId, string $inicio, string $fim): array
    {
        $tipos = PlanoConta::query()->pluck('tipo', 'id');

        $linhas = $this->efetivos($congregacaoId, $inicio, $fim)
            ->whereNotNull('plano_conta_id')
            ->groupBy('plano_conta_id', 'departamento_id')
            ->selectRaw("plano_conta_id, departamento_id, SUM(CASE WHEN tipo = 'entrada' THEN ROUND(valor * 100) ELSE -ROUND(valor * 100) END) AS centavos")
            ->toBase()
            ->get();

        $agrupado = [];

        foreach ($linhas as $linha) {
            $agrupado[] = [
                'plano_conta_id' => (int) $linha->plano_conta_id,
                'departamento_id' => $linha->departamento_id === null ? null : (int) $linha->departamento_id,
                'centavos' => (int) $linha->centavos * ($tipos[$linha->plano_conta_id] === 'despesa' ? -1 : 1),
            ];
        }

        return $agrupado;
    }

    /** Saldo das contas no fim do dia anterior a `$inicio`, para abrir o fluxo de caixa. */
    public function saldoAntesDe(?int $congregacaoId, string $inicio): float
    {
        $ate = CarbonImmutable::parse($inicio)->subDay()->toDateString();

        return (float) ContaFinanceira::query()
            ->when($congregacaoId !== null, fn (Builder $q) => $q->where('congregacao_id', $congregacaoId))
            ->get()
            ->sum(fn (ContaFinanceira $conta): float => (float) $this->livro->saldoDaConta($conta, $ate));
    }

    private function totalDoTipo(string $tipo, ?int $congregacaoId, string $inicio, string $fim): int
    {
        return Lancamento::saldoEmCentavos(
            $this->efetivos($congregacaoId, $inicio, $fim)->whereHas('plano', fn (Builder $q) => $q->where('tipo', $tipo)),
        );
    }

    /** @return Builder<Lancamento> */
    private function efetivos(?int $congregacaoId, string $inicio, string $fim): Builder
    {
        return Lancamento::query()
            ->efetivos()
            ->when($congregacaoId !== null, fn (Builder $q) => $q->where('lancamentos.congregacao_id', $congregacaoId))
            ->whereBetween('data_competencia', [$inicio, $fim]);
    }

    /** @param Builder<Contribuicao> $query */
    private function somar(Builder $query): float
    {
        return (float) $query->selectRaw('COALESCE(SUM(ROUND(valor * 100)), 0) / 100 AS total')->value('total');
    }
}
