<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\Orcamento;
use App\Models\OrcamentoItem;
use App\Models\PlanoConta;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\Financeiro\RelatorioFinanceiro;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OrcamentoController extends Controller
{
    public function __construct(private readonly RelatorioFinanceiro $relatorio) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $agora = now('America/Cuiaba');
        $congregacao = $usuario->veTodasCongregacoes()
            ? ($request->integer('congregacao_id') ?: Congregacao::sede()?->id)
            : $usuario->congregacao_id;
        $ano = $request->integer('ano') ?: (int) $agora->format('Y');
        $mes = max(1, min(12, $request->integer('mes') ?: (int) $agora->format('n')));
        $departamento = $request->filled('departamento_id') ? $request->integer('departamento_id') : null;

        $orcamento = Orcamento::query()->where('congregacao_id', $congregacao)->where('ano', $ano)->first();
        $itens = $orcamento === null ? collect() : $orcamento->itens()->get();

        return inertia('Financeiro/Orcamento', [
            'filtros' => [
                'congregacao_id' => $congregacao,
                'ano' => $ano,
                'mes' => $mes,
                'departamento_id' => $departamento === null ? '' : (string) $departamento,
            ],
            'orcamento' => $orcamento?->only(['id', 'status']),
            'planos' => PlanoConta::query()->where('aceita_lancamento', true)->where('ativa', true)->orderBy('codigo')->get(['id', 'codigo', 'nome', 'tipo']),
            'grade' => $itens->where('departamento_id', $departamento)
                ->map(fn (OrcamentoItem $item): array => ['plano_conta_id' => $item->plano_conta_id, 'mes' => $item->mes, 'valor' => (float) $item->valor])
                ->values()->all(),
            'comparativo' => $this->comparativo($itens, $congregacao, $ano, $mes),
            'departamentos' => Departamento::query()->visiveisPara($usuario)->orderBy('nome')->get()
                ->map(fn (Departamento $d): array => ['value' => (string) $d->id, 'label' => $d->nome])->all(),
            'congregacoes' => $usuario->veTodasCongregacoes() ? Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']) : [],
        ]);
    }

    /** Grava a grade do departamento escolhido. Aprovado muda e fica no Activity Log. */
    public function guardar(Request $request): RedirectResponse
    {
        $dados = $this->validarChave($request) + $request->validate([
            'departamento_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('departamentos', $request->integer('congregacao_id'))],
            'itens' => ['present', 'array', 'max:2000'],
            'itens.*.plano_conta_id' => ['required', 'integer', 'exists:plano_contas,id'],
            'itens.*.mes' => ['required', 'integer', 'between:1,12'],
            'itens.*.valor' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
        ]);

        DB::transaction(function () use ($dados): void {
            $orcamento = Orcamento::query()->firstOrCreate(['congregacao_id' => $dados['congregacao_id'], 'ano' => $dados['ano']]);
            $departamento = $dados['departamento_id'] ?? null;

            // Unique com departamento nulo nao segura no MySQL: quem garante e trocar a grade inteira.
            $orcamento->itens()->where('departamento_id', $departamento)->delete();

            foreach ($dados['itens'] as $item) {
                if ((float) $item['valor'] > 0) {
                    $orcamento->itens()->create([...$item, 'departamento_id' => $departamento]);
                }
            }

            if ($orcamento->status === 'aprovado') {
                activity('orcamento')->performedOn($orcamento)->log('Orçamento aprovado alterado');
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Orçamento salvo.']);

        return back();
    }

    /** Copia do ano anterior, com reajuste opcional. So para ano ainda sem nada lancado. */
    public function copiar(Request $request): RedirectResponse
    {
        $dados = $this->validarChave($request) + $request->validate(['percentual' => ['nullable', 'numeric', 'between:-100,1000']]);
        $fator = 1 + (float) ($dados['percentual'] ?? 0) / 100;

        $anterior = Orcamento::query()->where('congregacao_id', $dados['congregacao_id'])->where('ano', $dados['ano'] - 1)->first();

        if ($anterior === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Não há orçamento no ano anterior.']);

            return back();
        }

        $destino = Orcamento::query()->firstOrCreate(['congregacao_id' => $dados['congregacao_id'], 'ano' => $dados['ano']]);

        if ($destino->status === 'aprovado' || $destino->itens()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Este ano já tem orçamento preenchido.']);

            return back();
        }

        DB::transaction(function () use ($anterior, $destino, $fator): void {
            foreach ($anterior->itens()->get() as $item) {
                $destino->itens()->create([
                    ...$item->only(['plano_conta_id', 'departamento_id', 'mes']),
                    'valor' => round((float) $item->valor * $fator, 2),
                ]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Orçamento copiado.']);

        return back();
    }

    public function aprovar(Request $request): RedirectResponse
    {
        $dados = $this->validarChave($request);

        Orcamento::query()->where('congregacao_id', $dados['congregacao_id'])->where('ano', $dados['ano'])->firstOrFail()
            ->update(['status' => 'aprovado', 'aprovado_em' => now()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Orçamento aprovado.']);

        return back();
    }

    /** @return array{congregacao_id: int, ano: int} */
    private function validarChave(Request $request): array
    {
        /** @var array{congregacao_id: int, ano: int} */
        return $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'ano' => ['required', 'integer', 'between:2000,2100'],
        ]);
    }

    /**
     * Previsto contra realizado, no mes e no acumulado, por plano e por departamento.
     *
     * @param  iterable<OrcamentoItem>  $itens
     * @return array{planos: list<array<string, mixed>>, departamentos: list<array<string, mixed>>}
     */
    private function comparativo(iterable $itens, ?int $congregacao, int $ano, int $mes): array
    {
        $inicioAno = CarbonImmutable::create($ano, 1, 1);
        $inicioMes = CarbonImmutable::create($ano, $mes, 1);
        $fim = $inicioMes->endOfMonth()->toDateString();
        $realizadoMes = collect($this->relatorio->realizadoAgrupado($congregacao, $inicioMes->toDateString(), $fim));
        $realizadoAno = collect($this->relatorio->realizadoAgrupado($congregacao, $inicioAno->toDateString(), $fim));
        $previsto = collect($itens)->filter(fn (OrcamentoItem $item): bool => $item->mes <= $mes);

        $montar = function (string $campo, array $nomes) use ($previsto, $realizadoMes, $realizadoAno, $mes): array {
            $chaves = $previsto->pluck($campo)->merge($realizadoAno->pluck($campo))->unique();
            $linhas = [];

            foreach ($chaves as $chave) {
                if ($chave === null) {
                    continue;
                }

                $doMes = $previsto->where($campo, $chave)->where('mes', $mes)->sum(fn (OrcamentoItem $i): float => (float) $i->valor);
                $acumulado = $previsto->where($campo, $chave)->sum(fn (OrcamentoItem $i): float => (float) $i->valor);
                $realMes = $realizadoMes->where($campo, $chave)->sum('centavos') / 100;
                $realAno = $realizadoAno->where($campo, $chave)->sum('centavos') / 100;

                $linhas[] = [
                    'nome' => $nomes[$chave] ?? '',
                    'previsto_mes' => $doMes,
                    'realizado_mes' => $realMes,
                    'previsto_acumulado' => $acumulado,
                    'realizado_acumulado' => $realAno,
                    'variacao' => round($realAno - $acumulado, 2),
                    'percentual' => $acumulado > 0 ? round(($realAno - $acumulado) / $acumulado * 100, 1) : null,
                ];
            }

            return $linhas;
        };

        return [
            'planos' => $montar('plano_conta_id', PlanoConta::query()->get()->mapWithKeys(fn (PlanoConta $p): array => [$p->id => "{$p->codigo} {$p->nome}"])->all()),
            'departamentos' => $montar('departamento_id', Departamento::query()->pluck('nome', 'id')->all()),
        ];
    }
}
