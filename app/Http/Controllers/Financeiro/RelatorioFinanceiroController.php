<?php

namespace App\Http\Controllers\Financeiro;

use App\Exports\TabelaExport;
use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\ContaPagar;
use App\Models\Departamento;
use App\Models\Lancamento;
use App\Models\PlanoConta;
use App\Services\Financeiro\RelatorioFinanceiro;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/** Todos saem pelo mesmo blade da central; o que muda e a tabela. */
class RelatorioFinanceiroController extends Controller
{
    public const RELATORIOS = [
        'fluxo-de-caixa', 'demonstrativo', 'balancete', 'prestacao-de-contas',
        'contas-por-vencimento', 'contas-por-fornecedor', 'despesas-por-departamento',
    ];

    public function __construct(private readonly RelatorioFinanceiro $relatorio) {}

    public function gerar(Request $request, string $relatorio): Response
    {
        $usuario = $request->user();
        $congregacao = $usuario->veTodasCongregacoes()
            ? ($request->filled('congregacao_id') ? $request->integer('congregacao_id') : null)
            : $usuario->congregacao_id;
        $hoje = now('America/Cuiaba');
        $inicio = (string) $request->query('de', $hoje->copy()->startOfMonth()->toDateString());
        $fim = (string) $request->query('ate', $hoje->copy()->endOfMonth()->toDateString());

        $tabela = match ($relatorio) {
            'fluxo-de-caixa' => $this->fluxoDeCaixa($congregacao, $inicio, $fim),
            'demonstrativo' => $this->demonstrativo($congregacao, $inicio, $fim),
            'balancete' => $this->balancete($request, $congregacao),
            'prestacao-de-contas' => $this->prestacao($congregacao, $inicio, $fim),
            'contas-por-vencimento' => $this->contasPorVencimento($congregacao, $inicio, $fim),
            'contas-por-fornecedor' => $this->contasPorFornecedor($congregacao, $inicio, $fim),
            default => $this->despesasPorDepartamento($congregacao, $inicio, $fim),
        };

        if ($request->query('formato') === 'excel') {
            return Excel::download(new TabelaExport($tabela['colunas'], [...$tabela['linhas'], ...($tabela['totais'] === null ? [] : [$tabela['totais']])]), "{$relatorio}.xlsx");
        }

        return Pdf::loadView('pdf.relatorio', [
            ...$tabela,
            'congregacaoNome' => $congregacao === null ? 'IBPaz, todas as congregações' : Congregacao::query()->whereKey($congregacao)->value('nome'),
            'avisoLgpd' => false,
        ])->setPaper('a4', count($tabela['colunas']) > 5 ? 'landscape' : 'portrait')->download("{$relatorio}.pdf");
    }

    /** @return array<string, mixed> */
    private function fluxoDeCaixa(?int $congregacao, string $inicio, string $fim): array
    {
        $saldo = (int) round($this->relatorio->saldoAntesDe($congregacao, $inicio) * 100);
        $linhas = [[$this->data($inicio), 'Saldo anterior', '', '', $this->moeda($saldo / 100)]];

        $dias = Lancamento::query()
            ->efetivos()
            ->when($congregacao !== null, fn ($q) => $q->where('congregacao_id', $congregacao))
            ->whereBetween('data_competencia', [$inicio, $fim])
            ->get(['data_competencia', 'tipo', 'valor', 'transferencia_id'])
            ->groupBy(fn (Lancamento $l): string => $l->data_competencia->toDateString())
            ->sortKeys();

        foreach ($dias as $dia => $lancamentos) {
            $entrou = $lancamentos->where('tipo', 'entrada')->sum(fn (Lancamento $l): int => (int) round((float) $l->valor * 100));
            $saiu = $lancamentos->where('tipo', 'saida')->sum(fn (Lancamento $l): int => (int) round((float) $l->valor * 100));
            $saldo += $entrou - $saiu;
            $linhas[] = [$this->data((string) $dia), '', $this->moeda($entrou / 100), $this->moeda($saiu / 100), $this->moeda($saldo / 100)];
        }

        return $this->tabela('Fluxo de caixa', $this->periodo($inicio, $fim), ['Dia', 'Histórico', 'Entradas', 'Saídas', 'Saldo'], $linhas);
    }

    /** @return array<string, mixed> */
    private function demonstrativo(?int $congregacao, string $inicio, string $fim): array
    {
        [$linhas, $total] = $this->linhasPorPlano($congregacao, $inicio, $fim);

        return $this->tabela('Demonstrativo de receitas e despesas', $this->periodo($inicio, $fim), ['Código', 'Conta', 'Tipo', 'Total'], $linhas, [
            '', 'Resultado', '', $this->moeda($total['resultado']),
        ]);
    }

    /** @return array<string, mixed> */
    private function balancete(Request $request, ?int $congregacao): array
    {
        $ano = $request->integer('ano') ?: (int) now('America/Cuiaba')->format('Y');
        $mes = max(1, min(12, $request->integer('mes') ?: (int) now('America/Cuiaba')->format('n')));
        $referencia = CarbonImmutable::create($ano, $mes, 1);
        [$linhas, $total] = $this->linhasPorPlano($congregacao, $referencia->toDateString(), $referencia->endOfMonth()->toDateString());

        return $this->tabela('Balancete mensal', $referencia->format('m/Y'), ['Código', 'Conta', 'Tipo', 'Total'], $linhas, [
            '', 'Resultado', '', $this->moeda($total['resultado']),
        ]);
    }

    /** @return array<string, mixed> */
    private function prestacao(?int $congregacao, string $inicio, string $fim): array
    {
        [$linhas, $total] = $this->linhasPorPlano($congregacao, $inicio, $fim);

        $simples = array_map(fn (array $l): array => [$l[2] === 'Receita' ? 'Entrou' : 'Saiu', $l[1], $l[3]], $linhas);
        $sobra = $total['resultado'] >= 0 ? 'Sobrou no período' : 'Faltou no período';

        return $this->tabela('Prestação de contas', $this->periodo($inicio, $fim), ['', 'Para quê', 'Valor'], $simples, [
            '', $sobra, $this->moeda(abs($total['resultado'])),
        ]);
    }

    /** @return array<string, mixed> */
    private function contasPorVencimento(?int $congregacao, string $inicio, string $fim): array
    {
        $contas = ContaPagar::query()->emAberto()
            ->when($congregacao !== null, fn ($q) => $q->where('congregacao_id', $congregacao))
            ->whereBetween('vencimento', [$inicio, $fim])
            ->with('fornecedor:id,nome')
            ->orderBy('vencimento')
            ->get();

        $linhas = array_values($contas->map(fn (ContaPagar $c): array => [
            $c->vencimento->format('d/m/Y'), $c->descricao, $c->fornecedor->nome ?? '', ContaPagar::ROTULOS_STATUS[$c->status], $this->moeda((float) $c->valor),
        ])->all());

        return $this->tabela('Contas a pagar por vencimento', $this->periodo($inicio, $fim), ['Vencimento', 'Conta', 'Fornecedor', 'Situação', 'Valor'], $linhas, [
            '', 'Total', '', '', $this->moeda((float) $contas->sum('valor')),
        ]);
    }

    /** @return array<string, mixed> */
    private function contasPorFornecedor(?int $congregacao, string $inicio, string $fim): array
    {
        $contas = ContaPagar::query()->emAberto()
            ->when($congregacao !== null, fn ($q) => $q->where('congregacao_id', $congregacao))
            ->whereBetween('vencimento', [$inicio, $fim])
            ->with('fornecedor:id,nome')
            ->get();

        $linhas = array_values($contas
            ->groupBy(fn (ContaPagar $c): string => $c->fornecedor->nome ?? 'Sem fornecedor')
            ->sortKeys()
            ->map(fn ($grupo, $nome): array => [(string) $nome, (string) $grupo->count(), $this->moeda((float) $grupo->sum('valor'))])
            ->all());

        return $this->tabela('Contas a pagar por fornecedor', $this->periodo($inicio, $fim), ['Fornecedor', 'Contas', 'Valor'], $linhas);
    }

    /** @return array<string, mixed> */
    private function despesasPorDepartamento(?int $congregacao, string $inicio, string $fim): array
    {
        $nomes = Departamento::query()->pluck('nome', 'id');
        $tipos = PlanoConta::query()->pluck('tipo', 'id');

        $linhas = array_values(collect($this->relatorio->realizadoAgrupado($congregacao, $inicio, $fim))
            ->filter(fn (array $l): bool => $tipos[$l['plano_conta_id']] === 'despesa')
            ->groupBy(fn (array $l): string => $nomes[$l['departamento_id']] ?? 'Sem departamento')
            ->sortKeys()
            ->map(fn ($grupo, $nome): array => [(string) $nome, $this->moeda($grupo->sum('centavos') / 100)])
            ->all());

        return $this->tabela('Despesas por departamento', $this->periodo($inicio, $fim), ['Departamento', 'Total'], $linhas);
    }

    /** @return array{0: list<list<string>>, 1: array{receitas: float, despesas: float, resultado: float}} */
    private function linhasPorPlano(?int $congregacao, string $inicio, string $fim): array
    {
        $planos = PlanoConta::query()->get()->keyBy('id');

        $linhas = collect($this->relatorio->realizadoAgrupado($congregacao, $inicio, $fim))
            ->groupBy('plano_conta_id')
            ->map(fn ($grupo, $id): array => ['plano' => $planos[$id], 'centavos' => (int) $grupo->sum('centavos')])
            ->filter(fn (array $l): bool => $l['centavos'] !== 0)
            ->sortBy(fn (array $l): string => $l['plano']->codigo)
            ->map(fn (array $l): array => [
                $l['plano']->codigo,
                $l['plano']->nome,
                $l['plano']->tipo === 'receita' ? 'Receita' : 'Despesa',
                $this->moeda($l['centavos'] / 100),
            ])
            ->values()
            ->all();

        /** @var list<list<string>> $linhas */
        return [$linhas, $this->relatorio->resultado($congregacao, $inicio, $fim)];
    }

    /**
     * @param  list<string>  $colunas
     * @param  list<list<string>>  $linhas
     * @param  list<string>|null  $totais
     * @return array<string, mixed>
     */
    private function tabela(string $titulo, string $subtitulo, array $colunas, array $linhas, ?array $totais = null): array
    {
        return compact('titulo', 'subtitulo', 'colunas', 'linhas', 'totais');
    }

    private function periodo(string $inicio, string $fim): string
    {
        return $this->data($inicio).' a '.$this->data($fim);
    }

    private function data(string $data): string
    {
        return CarbonImmutable::parse($data)->format('d/m/Y');
    }

    private function moeda(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }
}
