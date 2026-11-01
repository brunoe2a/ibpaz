<?php

namespace App\Http\Controllers\Pg;

use App\Enums\StatusMembro;
use App\Exports\TabelaExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Pg\Concerns\RecorteDoPg;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PequenoGrupo;
use App\Models\PgLider;
use App\Models\PgParticipante;
use App\Models\PgRede;
use App\Models\PgRegiao;
use App\Models\PgReuniao;
use App\Models\PgTema;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\ArquivoDoSistema;
use App\Services\Pg\AcessoAoPg;
use App\Services\Pg\PequenosGrupos;
use App\Services\Pg\RelatoriosDePg;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PgController extends Controller
{
    use RecorteDoPg;

    public function __construct(
        private readonly PequenosGrupos $pgs,
        private readonly RelatoriosDePg $relatorios,
        private readonly AcessoAoPg $acesso,
        private readonly ArquivoDoSistema $arquivos,
    ) {}

    public function index(Request $request): Response
    {
        $this->garantirRecorte($request);
        $usuario = $request->user();
        $congregacao = $this->congregacaoDaTela($request);

        $filtros = $request->validate([
            'busca' => ['nullable', 'string', 'max:255'],
            'regiao_id' => ['nullable', 'integer'],
            'rede_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(PequenoGrupo::STATUS))],
        ]);
        $busca = trim((string) ($filtros['busca'] ?? ''));
        $regiao = (int) ($filtros['regiao_id'] ?? 0) ?: null;
        $rede = (int) ($filtros['rede_id'] ?? 0) ?: null;

        return inertia('Pg/Index', [
            'congregacao_id' => $congregacao,
            'congregacoes' => $usuario->veTodasCongregacoes() ? Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']) : [],
            'painel' => $this->relatorios->painel($congregacao),
            'pendentes' => $this->relatorios->pendentes($congregacao),
            'grupos' => $this->filtrarPorLocal($this->gruposDaTela($usuario, $congregacao), $regiao, $rede)
                ->when($filtros['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
                ->when($busca !== '', function (Builder $q) use ($busca): void {
                    $padrao = $this->padraoDeBusca($busca);

                    $q->where(fn (Builder $b) => $b->where('nome', 'like', $padrao)
                        ->orWhereHas('lideres', fn (Builder $l) => $l->whereNull('fim')->whereHas('membro', fn (Builder $m) => $m->where('nome', 'like', $padrao))));
                })
                ->with(['regiao:id,nome', 'lideres.membro:id,nome'])
                ->orderBy('nome')
                ->paginate(50)
                ->withQueryString()
                ->through(fn (PequenoGrupo $g): array => [
                    'id' => $g->id,
                    'nome' => $g->nome,
                    'regiao' => $g->regiao?->nome,
                    'lider' => $g->liderTitular()?->membro?->nome,
                    'status' => PequenoGrupo::STATUS[$g->status],
                    'dia_semana' => $g->dia_semana,
                    'horario' => $g->horario,
                ]),
            'filtros' => [
                'busca' => $busca,
                'congregacao_id' => (string) ($congregacao ?? ''),
                'regiao_id' => (string) ($regiao ?? ''),
                'rede_id' => (string) ($rede ?? ''),
                'status' => $filtros['status'] ?? '',
            ],
            'situacoes' => collect(PequenoGrupo::STATUS)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
            'redes' => PgRede::query()->where('congregacao_id', $congregacao)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (PgRede $r): array => ['value' => (string) $r->id, 'label' => $r->nome])->all(),
            'regioes' => $this->opcoesDeRegiao($usuario, $congregacao),
            'publicos' => collect(PequenoGrupo::PUBLICOS)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
            'membros' => $this->membros($congregacao),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->garantirRecorte($request);
        $dados = $this->validarGrupo($request);

        $grupo = PequenoGrupo::create([...$dados, 'inicio_em' => $dados['inicio_em'] ?? now('America/Cuiaba')->toDateString()]);

        return redirect()->route('pg.show', $grupo);
    }

    public function update(Request $request, PequenoGrupo $grupo): RedirectResponse
    {
        $this->garantirGrupo($request, $grupo);
        $grupo->update($this->validarGrupo($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'PG atualizado.']);

        return back();
    }

    public function show(Request $request, PequenoGrupo $grupo): Response
    {
        $this->garantirGrupo($request, $grupo);
        $usuario = $request->user();
        $grupo->load(['regiao.rede', 'lideres.membro:id,nome', 'anfitriao:id,nome']);
        $veEndereco = $this->acesso->veEndereco($usuario, $grupo);
        $veOracao = $this->acesso->vePedidosDeOracao($usuario, $grupo);

        $reunioes = $grupo->reunioes()->with('tema:id,titulo')->orderByDesc('data')->limit(52)->get();

        return inertia('Pg/Grupo', [
            'grupo' => [
                ...$grupo->only(['id', 'nome', 'status', 'regiao_id', 'dia_semana', 'horario', 'publico', 'congregacao_id', 'anfitriao_membro_id']),
                'status_rotulo' => PequenoGrupo::STATUS[$grupo->status],
                'regiao' => $grupo->regiao?->nome,
                'anfitriao' => $grupo->anfitriao?->nome,
                'inicio_em' => $grupo->inicio_em->toDateString(),
                'multiplicado_em' => $grupo->multiplicado_em?->toDateString(),
                ...($veEndereco ? $grupo->only(['endereco', 'bairro', 'cidade', 'lat', 'lng']) : ['endereco' => null, 'bairro' => null, 'cidade' => null, 'lat' => null, 'lng' => null]),
            ],
            've_endereco' => $veEndereco,
            'lideres' => $grupo->lideres->sortByDesc('inicio')->values()->map(fn (PgLider $l): array => [
                'id' => $l->id,
                'nome' => $l->membro?->nome,
                'papel' => PgLider::PAPEIS[$l->papel],
                'inicio' => $l->inicio->toDateString(),
                'fim' => $l->fim?->toDateString(),
            ])->all(),
            'participantes' => $grupo->participantes()->with(['membro:id,nome', 'visitante:id,nome'])->orderByRaw('CASE WHEN saida IS NULL THEN 0 ELSE 1 END')->orderBy('entrada')->get()
                ->map(fn (PgParticipante $p): array => [
                    'id' => $p->id,
                    'nome' => $p->pessoaNome(),
                    'entrada' => $p->entrada->toDateString(),
                    'saida' => $p->saida?->toDateString(),
                ])->all(),
            'reunioes' => $reunioes->map(fn (PgReuniao $r): array => [
                'id' => $r->id,
                'data' => $r->data->toDateString(),
                'realizada' => $r->realizada,
                'motivo' => $r->motivo_nao_realizada,
                'tema' => $r->tema->titulo ?? $r->tema_livre,
                'total' => $r->total,
                'pedidos_oracao' => $veOracao ? $r->pedidos_oracao : null,
            ])->all(),
            'evolucao' => [
                'rotulos' => array_values($reunioes->reverse()->map(fn (PgReuniao $r): string => $r->data->format('d/m'))->all()),
                'valores' => array_values($reunioes->reverse()->map(fn (PgReuniao $r): int => $r->total)->all()),
            ],
            'membros' => $this->membros($grupo->congregacao_id),
            'regioes' => $this->opcoesDeRegiao($usuario, $grupo->congregacao_id),
            'publicos' => collect(PequenoGrupo::PUBLICOS)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
            'outros_grupos' => PequenoGrupo::query()->emAtividade()->where('congregacao_id', $grupo->congregacao_id)->whereKeyNot($grupo->id)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (PequenoGrupo $g): array => ['value' => (string) $g->id, 'label' => $g->nome])->all(),
        ]);
    }

    public function guardarLider(Request $request, PequenoGrupo $grupo): RedirectResponse
    {
        $this->garantirGrupo($request, $grupo);

        $dados = $request->validate([
            'membro_id' => ['required', 'integer', new PertenceAMesmaCongregacao('membros', $grupo->congregacao_id)],
            'papel' => ['required', Rule::in(array_keys(PgLider::PAPEIS))],
        ]);

        $this->pgs->definirLider($grupo, (int) $dados['membro_id'], $dados['papel']);

        return back();
    }

    public function encerrarLider(Request $request, PequenoGrupo $grupo, PgLider $lider): RedirectResponse
    {
        $this->garantirGrupo($request, $grupo);
        abort_if($lider->pequeno_grupo_id !== $grupo->id, 404);

        $lider->update(['fim' => now('America/Cuiaba')->toDateString()]);

        return back();
    }

    public function guardarParticipante(Request $request, PequenoGrupo $grupo): RedirectResponse
    {
        $this->garantirGrupo($request, $grupo);

        $dados = $request->validate([
            'tipo' => ['required', Rule::in(['membro', 'visitante'])],
            'pessoa_id' => ['required', 'integer', new PertenceAMesmaCongregacao($request->input('tipo') === 'membro' ? 'membros' : 'visitantes', $grupo->congregacao_id)],
        ]);

        $this->pgs->adicionarParticipante($grupo, $dados['tipo'], (int) $dados['pessoa_id'], $request->boolean('confirmar'));

        return back();
    }

    public function registrarSaida(Request $request, PequenoGrupo $grupo, PgParticipante $participante): RedirectResponse
    {
        $this->garantirGrupo($request, $grupo);
        abort_if($participante->pequeno_grupo_id !== $grupo->id, 404);

        $participante->update(['saida' => now('America/Cuiaba')->toDateString()]);

        return back();
    }

    public function multiplicar(Request $request, PequenoGrupo $grupo): RedirectResponse
    {
        $this->garantirGrupo($request, $grupo);

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'lider_membro_id' => ['required', 'integer', new PertenceAMesmaCongregacao('membros', $grupo->congregacao_id)],
            'anfitriao_membro_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('membros', $grupo->congregacao_id)],
            'endereco' => ['nullable', 'string', 'max:255'],
            'bairro' => ['nullable', 'string', 'max:255'],
            'cidade' => ['nullable', 'string', 'max:255'],
            'participantes' => ['present', 'array'],
            'participantes.*' => ['integer'],
        ]);

        $novo = $this->pgs->multiplicar($grupo, $dados, array_map('intval', $dados['participantes']));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'PG multiplicado.']);

        return redirect()->route('pg.show', $novo);
    }

    public function encerrar(Request $request, PequenoGrupo $grupo): RedirectResponse
    {
        $this->garantirGrupo($request, $grupo);

        $dados = $request->validate(['destinos' => ['present', 'array'], 'destinos.*' => ['nullable', 'integer']]);
        $this->pgs->encerrar($grupo, $dados['destinos']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'PG encerrado.']);

        return back();
    }

    /** Mais antigo que o prazo so aqui, com quem administra o modulo. */
    public function lancar(Request $request, PequenoGrupo $grupo): RedirectResponse
    {
        $this->garantirGrupo($request, $grupo);

        $this->pgs->lancar(
            $grupo,
            self::validarReuniao($request),
            array_map('intval', (array) $request->input('presentes', [])),
            $request->user(),
            semPrazo: true,
            veSigilo: $this->acesso->vePedidosDeOracao($request->user(), $grupo),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Relatório lançado.']);

        return redirect()->route('pg.show', $grupo);
    }

    /**
     * Lancar ou corrigir: corrigir e relancar a mesma data, entao a tela e uma so.
     * Trocar a data recarrega, para mostrar o que ja esta gravado naquele dia.
     */
    public function formularioDeRelatorio(Request $request, PequenoGrupo $grupo): Response
    {
        $this->garantirGrupo($request, $grupo);

        $hoje = now('America/Cuiaba')->toDateString();
        $data = $request->validate(['data' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$hoje]])['data'] ?? $this->pgs->ultimaData($grupo) ?? $hoje;
        $veOracao = $this->acesso->vePedidosDeOracao($request->user(), $grupo);

        $reuniao = $grupo->reunioes()->whereDate('data', $data)->first();
        /** @var list<int> $presentes */
        $presentes = $reuniao?->presencas()->pluck('participante_id')->all() ?? [];

        return inertia('Pg/LancarRelatorio', [
            'grupo' => $grupo->only(['id', 'nome']),
            'data' => $data,
            've_oracao' => $veOracao,
            'participantes' => $this->relatorios->participantesDoFormulario($grupo, $data, $presentes),
            'temas' => $this->relatorios->temasDoFormulario($grupo->congregacao_id, 100),
            'inicial' => $reuniao === null ? null : [
                ...$reuniao->only(['realizada', 'motivo_nao_realizada', 'tema_id', 'tema_livre', 'crentes_maiores_12', 'crentes_menores_12', 'nao_crentes_maiores_12', 'nao_crentes_menores_12', 'obs_licao']),
                'obs_presenca' => $veOracao ? $reuniao->obs_presenca : null,
                'pedidos_oracao' => $veOracao ? $reuniao->pedidos_oracao : null,
                'presentes' => $veOracao ? $presentes : [],
            ],
        ]);
    }

    public function organizacao(Request $request): Response
    {
        $this->garantirRecorte($request);
        $congregacao = $this->congregacaoDaTela($request);

        return inertia('Pg/Organizacao', [
            'congregacao_id' => $congregacao,
            'redes' => PgRede::query()->where('congregacao_id', $congregacao)->with(['coordenador:id,nome', 'regioes.supervisor:id,nome'])->orderBy('nome')->get()
                ->map(fn (PgRede $r): array => [
                    'id' => $r->id,
                    'nome' => $r->nome,
                    'coordenador' => $r->coordenador?->nome,
                    'regioes' => $r->regioes->map(fn (PgRegiao $g): array => ['id' => $g->id, 'nome' => $g->nome, 'supervisor' => $g->supervisor?->nome])->all(),
                ])->all(),
            'membros' => $this->membros($congregacao),
        ]);
    }

    public function guardarRede(Request $request): RedirectResponse
    {
        $this->garantirRecorte($request);
        $congregacao = $request->integer('congregacao_id');

        PgRede::create($request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'nome' => ['required', 'string', 'max:255'],
            'coordenador_membro_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('membros', $congregacao)],
        ]));

        return back();
    }

    public function guardarRegiao(Request $request, PgRede $rede): RedirectResponse
    {
        $this->garantirRecorte($request);
        $usuario = $request->user();
        abort_if(! $usuario->veTodasCongregacoes() && $rede->congregacao_id !== $usuario->congregacao_id, 403);

        $rede->regioes()->create($request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'supervisor_membro_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('membros', $rede->congregacao_id)],
        ]));

        return back();
    }

    public function temas(Request $request): Response
    {
        $this->garantirRecorte($request);
        $congregacao = $this->congregacaoDaTela($request);

        return inertia('Pg/Temas', [
            'congregacao_id' => $congregacao,
            'temas' => PgTema::query()->where('congregacao_id', $congregacao)->latest('data')->limit(100)->get()
                ->map(fn (PgTema $t): array => [
                    'id' => $t->id,
                    'data' => $t->data->toDateString(),
                    'titulo' => $t->titulo,
                    'material_url' => $this->arquivos->url($t->material_pdf),
                ])->all(),
        ]);
    }

    public function guardarTema(Request $request): RedirectResponse
    {
        $this->garantirRecorte($request);

        $dados = $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'data_tema' => ['required', 'date'],
            'titulo' => ['required', 'string', 'max:255'],
            'material' => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
        ]);

        PgTema::create([
            'congregacao_id' => $dados['congregacao_id'],
            'data' => $dados['data_tema'],
            'titulo' => $dados['titulo'],
            'material_pdf' => $request->hasFile('material') ? $this->arquivos->guardar($request->file('material'), 'pg-temas') : null,
        ]);

        return back();
    }

    public function arvore(Request $request): Response
    {
        $this->garantirRecorte($request);
        $congregacao = $this->congregacaoDaTela($request);

        return inertia('Pg/Arvore', [
            'redes' => PgRede::query()->where('congregacao_id', $congregacao)->with(['regioes.grupos.lideres.membro:id,nome'])->orderBy('nome')->get()
                ->map(fn (PgRede $r): array => [
                    'id' => $r->id,
                    'nome' => $r->nome,
                    'regioes' => $r->regioes->map(fn (PgRegiao $g): array => [
                        'id' => $g->id,
                        'nome' => $g->nome,
                        'grupos' => $g->grupos->map(fn (PequenoGrupo $p): array => ['id' => $p->id, 'nome' => $p->nome, 'lider' => $p->liderTitular()?->membro?->nome])->all(),
                    ])->all(),
                ])->all(),
            'grupos' => PequenoGrupo::query()->where('congregacao_id', $congregacao)->orderBy('inicio_em')->get(['id', 'nome', 'origem_pg_id', 'status']),
        ]);
    }

    /** O pino e a casa de alguem: so entra no mapa quem pode ver o endereco. */
    public function mapa(Request $request): Response
    {
        $this->garantirRecorte($request);
        $usuario = $request->user();

        $grupos = PequenoGrupo::query()->visiveisPara($usuario)->emAtividade()->with('regiao.rede')->orderBy('nome')->get()
            ->filter(fn (PequenoGrupo $g): bool => $this->acesso->veEndereco($usuario, $g));

        return inertia('Pg/Mapa', [
            'pontos' => array_values($grupos->filter(fn (PequenoGrupo $g): bool => $g->lat !== null && $g->lng !== null)
                ->map(fn (PequenoGrupo $g): array => ['id' => $g->id, 'nome' => $g->nome, 'lat' => (float) $g->lat, 'lng' => (float) $g->lng])->all()),
            'sem_ponto' => array_values($grupos->filter(fn (PequenoGrupo $g): bool => $g->lat === null || $g->lng === null)
                ->map(fn (PequenoGrupo $g): array => ['id' => $g->id, 'nome' => $g->nome, 'endereco' => $g->endereco, 'cidade' => $g->cidade])->all()),
        ]);
    }

    /** Declaracao do pre-cadastro sem vinculo. A sugestao e so sugestao: nada automatico. */
    public function declarados(Request $request): Response
    {
        $this->garantirRecorte($request);
        $usuario = $request->user();

        $grupos = PequenoGrupo::query()->visiveisPara($usuario)->emAtividade()->get(['id', 'nome']);

        $membros = Membro::query()->visiveisPara($usuario)
            ->where('pertence_pg', true)
            ->whereDoesntHave('participacoesEmPg', fn ($q) => $q->whereNull('saida'))
            ->orderBy('nome')
            ->get(['id', 'nome', 'pg_qual']);

        return inertia('Pg/Declarados', [
            'pessoas' => array_values($membros->map(function (Membro $m) use ($grupos): array {
                $qual = mb_strtolower(trim((string) $m->pg_qual));

                return [
                    'id' => $m->id,
                    'nome' => $m->nome,
                    'pg_qual' => $m->pg_qual,
                    'sugestoes' => $qual === '' ? [] : array_values($grupos
                        ->filter(fn (PequenoGrupo $g): bool => str_contains(mb_strtolower($g->nome), $qual) || str_contains($qual, mb_strtolower($g->nome)))
                        ->map(fn (PequenoGrupo $g): array => ['id' => $g->id, 'nome' => $g->nome])
                        ->all()),
                ];
            })->all()),
        ]);
    }

    public function relatorioPdf(Request $request, PequenoGrupo $grupo, PgReuniao $reuniao): HttpResponse
    {
        $this->garantirGrupo($request, $grupo);
        abort_if($reuniao->pequeno_grupo_id !== $grupo->id, 404);

        return self::pdfDaReuniao($reuniao, $grupo, $this->acesso->vePedidosDeOracao($request->user(), $grupo));
    }

    public static function pdfDaReuniao(PgReuniao $reuniao, PequenoGrupo $grupo, bool $veOracao): HttpResponse
    {
        $grupo->loadMissing('lideres.membro:id,nome');

        // Lista de presentes tem a mesma regra de obs_presenca: sem acesso, nem carrega.
        if ($veOracao) {
            $reuniao->load(PgReuniao::COM_PRESENTES);
        }

        return Pdf::loadView('pdf.relatorio-pg', [
            'reuniao' => $reuniao->load(['tema:id,titulo']),
            'grupo' => $grupo,
            'lider' => $grupo->liderEm($reuniao->data->toDateString())?->membro?->nome,
            'presentes' => $veOracao ? $reuniao->nomesDosPresentes() : [],
            'veOracao' => $veOracao,
        ])->setPaper('a4')->download("relatorio-pg-{$reuniao->id}.pdf");
    }

    public function consolidadoPdf(Request $request): HttpResponse
    {
        $this->garantirRecorte($request);
        [$inicio, $fim] = $this->periodo($request);
        $congregacao = $this->congregacaoDaTela($request);
        [$regiao, $rede] = $this->localDaExportacao($request);

        $dados = $this->relatorios->consolidado($congregacao, $inicio, $fim, $regiao, $rede);

        $linhas = array_map(fn (array $l): array => [
            date('d/m/Y', (int) strtotime($l['data'])), (string) $l['regiao'], (string) $l['realizadas'], (string) $l['nao_realizadas'],
            (string) $l['crentes_maiores_12'], (string) $l['crentes_menores_12'], (string) $l['nao_crentes_maiores_12'], (string) $l['nao_crentes_menores_12'], (string) $l['total'],
        ], $dados);

        $somar = fn (string $campo): string => (string) array_sum(array_column($dados, $campo));

        $nomeDaRegiao = $regiao === null ? null : PgRegiao::query()->whereKey($regiao)->whereIn('rede_id', PgRede::query()->where('congregacao_id', $congregacao)->select('id'))->value('nome');
        $nomeDaRede = $rede === null ? null : PgRede::query()->whereKey($rede)->where('congregacao_id', $congregacao)->value('nome');

        return Pdf::loadView('pdf.relatorio', [
            'titulo' => 'Consolidado dos PGs',
            'subtitulo' => implode(' · ', array_filter([
                date('d/m/Y', (int) strtotime($inicio)).' a '.date('d/m/Y', (int) strtotime($fim)),
                $nomeDaRede === null ? null : "Rede {$nomeDaRede}",
                $nomeDaRegiao === null ? null : "Região {$nomeDaRegiao}",
            ])),
            'linhas' => $linhas,
            'totais' => [
                'Total', '', $somar('realizadas'), $somar('nao_realizadas'), $somar('crentes_maiores_12'), $somar('crentes_menores_12'),
                $somar('nao_crentes_maiores_12'), $somar('nao_crentes_menores_12'), $somar('total'),
            ],
            'colunas' => ['Data', 'Região', 'Reuniões', 'Não realizadas', 'Crentes +12', 'Crentes -12', 'Não crentes +12', 'Não crentes -12', 'Total'],
            'congregacaoNome' => 'IBPaz', 'avisoLgpd' => false,
        ])->setPaper('a4', 'landscape')->download('consolidado-pgs.pdf');
    }

    /**
     * Numeros. Pedido de oracao e observacao nao saem em planilha. A lista de presenca
     * sai por PG, so para quem pode ve-la, e a coluna some se a pessoa nao ve nenhuma.
     */
    public function excel(Request $request): BinaryFileResponse
    {
        $this->garantirRecorte($request);
        [$inicio, $fim] = $this->periodo($request);
        $usuario = $request->user();
        [$regiao, $rede] = $this->localDaExportacao($request);
        $vePresenca = $this->acesso->filtroDeOracao($usuario);

        $reunioes = PgReuniao::query()->whereBetween('data', [$inicio, $fim])
            ->whereIn('pequeno_grupo_id', $this->filtrarPorLocal($this->gruposDaTela($usuario, $this->congregacaoDaTela($request)), $regiao, $rede)->select('id'))
            ->with(['grupo.regiao:id,nome', 'grupo.lideres.membro:id,nome', 'tema:id,titulo'])
            ->orderBy('data')
            ->get();

        $comLista = $reunioes->filter(fn (PgReuniao $r): bool => $r->grupo !== null && $vePresenca($r->grupo));
        $comLista->load(PgReuniao::COM_PRESENTES);
        $temLista = $comLista->isNotEmpty();

        $linhas = array_values($reunioes->map(fn (PgReuniao $r): array => [
            $r->data->format('d/m/Y'), (string) $r->grupo?->nome, (string) $r->grupo?->liderEm($r->data->toDateString())?->membro?->nome,
            (string) $r->grupo?->regiao?->nome, (string) $r->temaDoDia(), $r->realizada ? 'Sim' : 'Não',
            (string) $r->crentes_maiores_12, (string) $r->crentes_menores_12, (string) $r->nao_crentes_maiores_12, (string) $r->nao_crentes_menores_12, (string) $r->total,
            ...($temLista ? [$comLista->contains($r) ? implode(', ', $r->nomesDosPresentes()) : ''] : []),
        ])->all());

        $colunas = ['Data', 'PG', 'Líder', 'Região', 'Tema', 'Realizada', 'Crentes +12', 'Crentes -12', 'Não crentes +12', 'Não crentes -12', 'Total', ...($temLista ? ['Lista de presença'] : [])];

        return Excel::download(new TabelaExport($colunas, $linhas), 'reunioes-pg.xlsx');
    }

    /** @return array<string, mixed> */
    public static function validarReuniao(Request $request): array
    {
        return $request->validate([
            'data_reuniao' => ['required', 'date'],
            'realizada' => ['boolean'],
            'motivo_nao_realizada' => ['nullable', 'string', 'max:255'],
            'tema_id' => ['nullable', 'integer', 'exists:pg_temas,id'],
            'tema_livre' => ['nullable', 'string', 'max:255'],
            'crentes_maiores_12' => ['nullable', 'integer', 'min:0', 'max:999'],
            'crentes_menores_12' => ['nullable', 'integer', 'min:0', 'max:999'],
            'nao_crentes_maiores_12' => ['nullable', 'integer', 'min:0', 'max:999'],
            'nao_crentes_menores_12' => ['nullable', 'integer', 'min:0', 'max:999'],
            'obs_presenca' => ['nullable', 'string', 'max:5000'],
            'obs_licao' => ['nullable', 'string', 'max:5000'],
            'pedidos_oracao' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    /** @return array{0: string, 1: string} */
    private function periodo(Request $request): array
    {
        $hoje = now('America/Cuiaba');

        // `?de=` chega nulo do ConvertEmptyStringsToNull, entao o padrao nao pode vir do query().
        $periodo = Validator::validate([
            'de' => $request->query('de') ?: $hoje->copy()->startOfMonth()->toDateString(),
            'ate' => $request->query('ate') ?: $hoje->toDateString(),
        ], [
            'de' => ['date_format:Y-m-d'],
            'ate' => ['date_format:Y-m-d', 'after_or_equal:de'],
        ]);

        return [$periodo['de'], $periodo['ate']];
    }

    /** @return array{0: int|null, 1: int|null} regiao e rede */
    private function localDaExportacao(Request $request): array
    {
        return [$request->integer('regiao_id') ?: null, $request->integer('rede_id') ?: null];
    }

    /**
     * @param  Builder<PequenoGrupo>  $grupos
     * @return Builder<PequenoGrupo>
     */
    private function filtrarPorLocal(Builder $grupos, ?int $regiao, ?int $rede): Builder
    {
        return $grupos
            ->when($regiao !== null, fn (Builder $q) => $q->where('regiao_id', $regiao))
            ->when($rede !== null, fn (Builder $q) => $q->whereIn('regiao_id', PgRegiao::query()->where('rede_id', $rede)->select('id')));
    }

    /** @return array<string, mixed> */
    private function validarGrupo(Request $request): array
    {
        $congregacao = $request->integer('congregacao_id');

        return $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'regiao_id' => ['nullable', 'integer', Rule::exists('pg_regioes', 'id')->where(
                fn ($q) => $q->whereIn('rede_id', PgRede::query()->where('congregacao_id', $congregacao)->select('id')),
            )],
            'nome' => ['required', 'string', 'max:255'],
            'anfitriao_membro_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('membros', $congregacao)],
            'endereco' => ['nullable', 'string', 'max:255'],
            'bairro' => ['nullable', 'string', 'max:255'],
            'cidade' => ['nullable', 'string', 'max:255'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'dia_semana' => ['nullable', 'integer', 'between:0,6'],
            'horario' => ['nullable', 'date_format:H:i,H:i:s'],
            'publico' => ['required', Rule::in(array_keys(PequenoGrupo::PUBLICOS))],
            'inicio_em' => ['nullable', 'date'],
        ]);
    }

    /** @return list<array{value: string, label: string}> */
    private function membros(?int $congregacao): array
    {
        return array_values(Membro::query()->where('congregacao_id', $congregacao)->where('status', StatusMembro::Ativo)->orderBy('nome')->get(['id', 'nome'])
            ->map(fn (Membro $m): array => ['value' => (string) $m->id, 'label' => $m->nome])->all());
    }
}
