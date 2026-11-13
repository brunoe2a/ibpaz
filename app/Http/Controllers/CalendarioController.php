<?php

namespace App\Http\Controllers;

use App\Enums\StatusMembro;
use App\Enums\TipoProgramacao;
use App\Http\Requests\ProgramacaoRequest;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\Evento;
use App\Models\Membro;
use App\Models\Programacao;
use App\Models\ProgramacaoResponsavel;
use App\Models\ProgramacaoSerie;
use App\Models\Setor;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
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
        $visao = in_array($request->query('visao'), ['mes', 'semana'], true) ? (string) $request->query('visao') : 'ano';
        $mes = $this->mesDaTela($request);
        $filtros = [
            'ano' => (string) $ano,
            'mes' => (string) $mes,
            'visao' => $visao,
            'tipo' => (string) $request->query('tipo', ''),
            'departamento_id' => (string) $request->query('departamento_id', ''),
            'setor_id' => (string) $request->query('setor_id', ''),
            'semana' => $this->semanaDaTela($request),
            'meus' => $request->boolean('meus') ? '1' : '',
            'congregacao_id' => (string) $request->query('congregacao_id', ''),
        ];

        // A visão mensal não recarrega o ano inteiro à toa: o período muda com
        // a visão escolhida.
        [$inicio, $fim] = match ($visao) {
            'semana' => [
                CarbonImmutable::parse($filtros['semana'])->startOfWeek(CarbonInterface::SUNDAY),
                CarbonImmutable::parse($filtros['semana'])->endOfWeek(CarbonInterface::SATURDAY),
            ],
            'mes' => [
                CarbonImmutable::create($ano, $mes, 1)->startOfMonth(),
                CarbonImmutable::create($ano, $mes, 1)->endOfMonth(),
            ],
            default => [
                CarbonImmutable::create($ano, 1, 1)->startOfYear(),
                CarbonImmutable::create($ano, 1, 1)->endOfYear(),
            ],
        };

        $programacoes = Programacao::query()
            ->visiveisPara(
                $request->user(),
                $filtros['congregacao_id'] === '' ? null : (int) $filtros['congregacao_id'],
            )
            ->noPeriodo($inicio->format('Y-m-d'), $fim->format('Y-m-d'))
            ->when($filtros['tipo'] !== '', fn ($q) => $q->where('tipo', $filtros['tipo']))
            ->when($filtros['setor_id'] !== '', fn ($q) => $q->where('setor_id', $filtros['setor_id']))
            ->when($filtros['meus'] === '1', fn ($q) => $q->whereHas(
                'responsaveis',
                fn ($r) => $r->where('membro_id', $request->user()->membro_id ?? 0),
            ))
            ->when($filtros['departamento_id'] !== '', fn ($q) => $q->where('departamento_id', $filtros['departamento_id']))
            ->with(['departamento:id,nome', 'evento:id,nome', 'congregacao:id,nome', 'setor:id,nome', 'responsaveis.membro:id,nome', 'responsaveis.departamento:id,nome'])
            ->orderBy('data_inicio')
            ->orderBy('hora_inicio')
            ->get();

        return inertia('Calendario/Index', [
            'programacoes' => $this->paraTela($programacoes, $request),
            'filtros' => $filtros,
            'periodo' => [
                'ano' => $ano,
                'mes' => $mes,
                'rotulo' => match ($visao) {
                    'semana' => $inicio->format('d/m').' a '.$fim->format('d/m/Y'),
                    'mes' => ucfirst($inicio->translatedFormat('F \d\e Y')),
                    default => (string) $ano,
                },
                'semana_anterior' => $inicio->subWeek()->format('Y-m-d'),
                'semana_seguinte' => $inicio->addWeek()->format('Y-m-d'),
            ],
            'setores' => Setor::query()->visiveisPara($request->user())->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Setor $s): array => ['value' => (string) $s->id, 'label' => $s->nome])->all(),
            'membros' => Membro::query()->visiveisPara($request->user())->where('status', StatusMembro::Ativo)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Membro $m): array => ['value' => (string) $m->id, 'label' => $m->nome])->all(),
            'funcoes' => collect(ProgramacaoResponsavel::FUNCOES)
                ->map(fn (string $rotulo, string $valor): array => ['value' => $valor, 'label' => $rotulo])->values()->all(),
            'series' => ProgramacaoSerie::query()
                ->where('ativa', true)
                ->when(! $request->user()->veTodasCongregacoes(), fn ($q) => $q->where('congregacao_id', $request->user()->congregacao_id))
                ->orderBy('titulo')
                ->get(['id', 'titulo', 'frequencia', 'dia_semana', 'hora_inicio']),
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
        $programacao = Programacao::create($request->dadosDaProgramacao());

        $this->avisar($programacao, 'Programação criada.');

        return back();
    }

    public function update(ProgramacaoRequest $request, Programacao $programacao): RedirectResponse
    {
        $this->garantirAcesso($request, $programacao);

        $dados = $request->dadosDaProgramacao();
        $programacao->update([...$dados, 'editada_manualmente' => $programacao->serie_id !== null]);

        if ($request->input('alcance') === 'proximas' && $programacao->serie_id !== null) {
            $this->aplicarNasProximas($programacao, $dados);
        }

        $this->avisar($programacao, 'Programação atualizada.');

        return back();
    }

    public function destroy(Request $request, Programacao $programacao): RedirectResponse
    {
        abort_unless($request->user()->can('calendario.deletar'), 403);
        $this->garantirAcesso($request, $programacao);

        $programacao->delete();

        // So para a frente: culto que ja aconteceu nao sai do historico.
        if ($request->input('alcance') === 'proximas' && $programacao->serie_id !== null) {
            Programacao::query()
                ->where('serie_id', $programacao->serie_id)
                ->where('data_inicio', '>', $programacao->data_inicio->toDateString())
                ->where('editada_manualmente', false)
                ->get()
                ->each(fn (Programacao $ocorrencia) => $ocorrencia->delete());
        }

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
     * Muda o que e igual em toda ocorrencia. A data fica: cada uma tem a sua.
     *
     * @param  array<string, mixed>  $dados
     */
    private function aplicarNasProximas(Programacao $programacao, array $dados): void
    {
        $campos = array_intersect_key($dados, array_flip([
            'titulo', 'tipo', 'hora_inicio', 'hora_fim', 'local', 'departamento_id', 'setor_id', 'descricao', 'cor', 'visibilidade',
        ]));

        Programacao::query()
            ->where('serie_id', $programacao->serie_id)
            ->where('data_inicio', '>', $programacao->data_inicio->toDateString())
            ->where('editada_manualmente', false)
            ->get()
            ->each(fn (Programacao $ocorrencia) => $ocorrencia->update($campos));

        // A serie leva a visibilidade junto: e dela que o gerador tira as datas novas.
        // Visibilidade vazia nao muda nada (o formulario sempre manda uma).
        $daSerie = array_intersect_key($campos, array_flip([
            'titulo', 'tipo', 'hora_inicio', 'hora_fim', 'local', 'departamento_id', 'setor_id', 'visibilidade',
        ]));

        if (($daSerie['visibilidade'] ?? null) === null) {
            unset($daSerie['visibilidade']);
        }

        $programacao->serie?->update($daSerie);
    }

    /** Conflito de setor so avisa: as vezes e o mesmo grupo, e quem decide e a pessoa. */
    private function avisar(Programacao $programacao, string $sucesso): void
    {
        $conflito = $programacao->conflitoDeSetor();

        Inertia::flash('toast', $conflito === null
            ? ['type' => 'success', 'message' => $sucesso]
            : ['type' => 'info', 'message' => "{$sucesso} Atenção: o setor já está reservado para {$conflito->tituloPara(null)}."]);
    }

    private function semanaDaTela(Request $request): string
    {
        $semana = (string) $request->query('semana', '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $semana) === 1 ? $semana : now('America/Cuiaba')->toDateString();
    }

    /**
     * @param  Collection<int, Programacao>  $programacoes
     * @return array<int, array<string, mixed>>
     */
    private function paraTela(Collection $programacoes, Request $request): array
    {
        $lista = [];

        foreach ($programacoes as $programacao) {
            $lista[] = [
                'id' => $programacao->id,
                'titulo' => $programacao->tituloPara($request->user()),
                'serie_id' => $programacao->serie_id,
                'setor_id' => $programacao->setor_id,
                'setor_nome' => $programacao->setor?->nome,
                'visibilidade' => $programacao->visibilidade,
                'responsaveis' => $programacao->responsaveis->map(fn (ProgramacaoResponsavel $r): array => [
                    'id' => $r->id,
                    'funcao' => ProgramacaoResponsavel::FUNCOES[$r->funcao] ?? $r->funcao,
                    'nome' => $r->nomeExibido(),
                ])->all(),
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
