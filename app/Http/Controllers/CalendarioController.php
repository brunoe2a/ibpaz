<?php

namespace App\Http\Controllers;

use App\Enums\TipoProgramacao;
use App\Http\Requests\ProgramacaoRequest;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\Evento;
use App\Models\Programacao;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Calendario anual da IBPaz — visao anual e mensal.
 */
class CalendarioController extends Controller
{
    public function index(Request $request): Response
    {
        $ano = $this->anoDaTela($request);
        $visao = $request->query('visao') === 'mes' ? 'mes' : 'ano';
        $mes = $this->mesDaTela($request);
        $filtros = [
            'ano' => (string) $ano,
            'mes' => (string) $mes,
            'visao' => $visao,
            'tipo' => (string) $request->query('tipo', ''),
            'departamento_id' => (string) $request->query('departamento_id', ''),
            'congregacao_id' => (string) $request->query('congregacao_id', ''),
        ];

        // A visão mensal não recarrega o ano inteiro à toa: o período muda com
        // a visão escolhida.
        $inicio = $visao === 'mes'
            ? CarbonImmutable::create($ano, $mes, 1)->startOfMonth()
            : CarbonImmutable::create($ano, 1, 1)->startOfYear();
        $fim = $visao === 'mes' ? $inicio->endOfMonth() : $inicio->endOfYear();

        $programacoes = Programacao::query()
            ->visiveisPara(
                $request->user(),
                $filtros['congregacao_id'] === '' ? null : (int) $filtros['congregacao_id'],
            )
            ->noPeriodo($inicio->format('Y-m-d'), $fim->format('Y-m-d'))
            ->when($filtros['tipo'] !== '', fn ($q) => $q->where('tipo', $filtros['tipo']))
            ->when($filtros['departamento_id'] !== '', fn ($q) => $q->where('departamento_id', $filtros['departamento_id']))
            ->with(['departamento:id,nome', 'evento:id,nome', 'congregacao:id,nome'])
            ->orderBy('data_inicio')
            ->orderBy('hora_inicio')
            ->get();

        return inertia('Calendario/Index', [
            'programacoes' => $this->paraTela($programacoes),
            'filtros' => $filtros,
            'periodo' => [
                'ano' => $ano,
                'mes' => $mes,
                'rotulo' => $visao === 'mes'
                    ? ucfirst($inicio->translatedFormat('F \d\e Y'))
                    : (string) $ano,
            ],
            'congregacoes' => $this->congregacoes(),
            'departamentos' => $this->departamentosParaSelect($request),
            'eventos' => $this->eventosParaSelect($request),
            'opcoes' => ['tipos' => TipoProgramacao::paraSelect()],
            'estatisticas' => [
                'no_periodo' => $programacoes->count(),
                'cultos' => $programacoes->where('tipo', TipoProgramacao::Culto)->count(),
                'eventos' => $programacoes->where('tipo', TipoProgramacao::Evento)->count(),
                'ligadas_a_evento' => $programacoes->whereNotNull('evento_id')->count(),
            ],
        ]);
    }

    public function store(ProgramacaoRequest $request): RedirectResponse
    {
        Programacao::create($request->dadosDaProgramacao());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Programação criada.']);

        return back();
    }

    public function update(ProgramacaoRequest $request, Programacao $programacao): RedirectResponse
    {
        $this->garantirAcesso($request, $programacao);
        $programacao->update($request->dadosDaProgramacao());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Programação atualizada.']);

        return back();
    }

    public function destroy(Request $request, Programacao $programacao): RedirectResponse
    {
        abort_unless($request->user()->can('calendario.deletar'), 403);
        $this->garantirAcesso($request, $programacao);

        $programacao->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Programação removida.']);

        return back();
    }

    /** Programação do período em PDF, para distribuir à liderança. */
    public function pdf(Request $request): HttpResponse
    {
        abort_unless($request->user()->can('calendario.visualizar'), 403);

        $ano = $this->anoDaTela($request);
        $inicio = CarbonImmutable::create($ano, 1, 1)->startOfYear();
        $fim = $inicio->endOfYear();

        $programacoes = Programacao::query()
            ->visiveisPara($request->user())
            ->noPeriodo($inicio->format('Y-m-d'), $fim->format('Y-m-d'))
            ->with(['departamento:id,nome', 'congregacao:id,nome'])
            ->orderBy('data_inicio')
            ->orderBy('hora_inicio')
            ->get();

        return Pdf::loadView('pdf.programacao-anual', [
            'programacoes' => $programacoes,
            'ano' => $ano,
            'congregacaoNome' => $programacoes->first()?->congregacao->nome ?? 'IBPaz',
        ])
            ->setPaper('a4')
            ->download('programacao-'.$ano.'.pdf');
    }

    // ------------------------------------------------------------- Internos

    /**
     * @param  Collection<int, Programacao>  $programacoes
     * @return array<int, array<string, mixed>>
     */
    private function paraTela(Collection $programacoes): array
    {
        $lista = [];

        foreach ($programacoes as $programacao) {
            $lista[] = [
                'id' => $programacao->id,
                'titulo' => $programacao->titulo,
                'tipo' => $programacao->tipo->value,
                'tipo_rotulo' => $programacao->tipo->rotulo(),
                'cor' => $programacao->corDoCalendario(),
                'data_inicio' => $programacao->data_inicio->format('Y-m-d'),
                'data_fim' => $programacao->data_fim?->format('Y-m-d'),
                'hora_inicio' => $programacao->hora_inicio,
                'hora_fim' => $programacao->hora_fim,
                'local' => $programacao->local,
                'departamento_id' => $programacao->departamento_id,
                'departamento_nome' => $programacao->departamento?->nome,
                'evento_id' => $programacao->evento_id,
                'evento_nome' => $programacao->evento?->nome,
                'descricao' => $programacao->descricao,
                'congregacao_id' => $programacao->congregacao_id,
            ];
        }

        return $lista;
    }

    private function anoDaTela(Request $request): int
    {
        $ano = (int) $request->query('ano', 0);

        return $ano >= 2000 && $ano <= 2100 ? $ano : (int) now()->year;
    }

    private function mesDaTela(Request $request): int
    {
        $mes = (int) $request->query('mes', 0);

        return $mes >= 1 && $mes <= 12 ? $mes : (int) now()->month;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function departamentosParaSelect(Request $request): array
    {
        $lista = [];

        foreach (
            Departamento::query()
                ->visiveisPara($request->user())
                ->orderBy('nome')
                ->get(['id', 'nome']) as $departamento
        ) {
            $lista[] = ['value' => (string) $departamento->id, 'label' => $departamento->nome];
        }

        return $lista;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function eventosParaSelect(Request $request): array
    {
        $lista = [];

        foreach (
            Evento::query()
                ->visiveisPara($request->user())
                ->orderByDesc('data_inicio')
                ->limit(100)
                ->get(['id', 'nome']) as $evento
        ) {
            $lista[] = ['value' => (string) $evento->id, 'label' => $evento->nome];
        }

        return $lista;
    }

    /**
     * @return Collection<int, mixed>
     */
    private function congregacoes(): Collection
    {
        return Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']);
    }

    private function garantirAcesso(Request $request, Programacao $programacao): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $programacao->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }
}
