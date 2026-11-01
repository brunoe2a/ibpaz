<?php

namespace App\Http\Controllers\Pg;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pg\Concerns\RecorteDoPg;
use App\Models\Congregacao;
use App\Models\PgReuniao;
use App\Models\PgTema;
use App\Services\Pg\AcessoAoPg;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Response;

/** Todos os relatorios que a pessoa alcanca, sem passar PG por PG. */
class RelatoriosController extends Controller
{
    use RecorteDoPg;

    public function __construct(private readonly AcessoAoPg $acesso) {}

    public function index(Request $request): Response
    {
        $this->garantirRecorte($request);
        $usuario = $request->user();
        $congregacao = $this->congregacaoDaTela($request);

        $filtros = $request->validate([
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d'],
            'realizada' => ['nullable', 'in:sim,nao'],
            'pequeno_grupo_id' => ['nullable', 'integer'],
            'regiao_id' => ['nullable', 'integer'],
            'tema_id' => ['nullable', 'integer'],
            'busca' => ['nullable', 'string', 'max:255'],
        ]);
        $busca = trim((string) ($filtros['busca'] ?? ''));

        $reunioes = PgReuniao::query()
            ->whereIn('pequeno_grupo_id', $this->gruposDaTela($usuario, $congregacao)
                ->when($filtros['regiao_id'] ?? null, fn (Builder $g, $id) => $g->where('regiao_id', $id))
                ->select('id'))
            ->when($filtros['pequeno_grupo_id'] ?? null, fn (Builder $q, $id) => $q->where('pequeno_grupo_id', $id))
            ->when($filtros['tema_id'] ?? null, fn (Builder $q, $id) => $q->where('tema_id', $id))
            ->when($filtros['de'] ?? null, fn (Builder $q, $data) => $q->whereDate('data', '>=', $data))
            ->when($filtros['ate'] ?? null, fn (Builder $q, $data) => $q->whereDate('data', '<=', $data))
            ->when($filtros['realizada'] ?? null, fn (Builder $q, $valor) => $q->where('realizada', $valor === 'sim'))
            // Pedido e observacao ficam de fora da busca: um acerto ja revelaria o texto.
            ->when($busca !== '', function (Builder $q) use ($busca): void {
                $padrao = $this->padraoDeBusca($busca);

                $q->where(fn (Builder $b) => $b->where('tema_livre', 'like', $padrao)
                    ->orWhereHas('tema', fn (Builder $t) => $t->where('titulo', 'like', $padrao))
                    ->orWhereHas('grupo', fn (Builder $g) => $g->where('nome', 'like', $padrao)));
            })
            ->with(['grupo.regiao:id,nome', 'grupo.lideres.membro:id,nome', 'tema:id,titulo'])
            ->orderByDesc('data')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (PgReuniao $r): array => [
                'id' => $r->id,
                'data' => $r->data->toDateString(),
                'pg' => $r->grupo?->nome,
                'regiao' => $r->grupo?->regiao?->nome,
                'lider' => $r->grupo?->liderEm($r->data->toDateString())?->membro?->nome,
                'tema' => $r->temaDoDia(),
                'realizada' => $r->realizada,
                'total' => $r->total,
            ]);

        return inertia('Pg/Relatorios', [
            'reunioes' => $reunioes,
            'filtros' => [
                'busca' => $busca,
                'congregacao_id' => (string) ($congregacao ?? ''),
                'pequeno_grupo_id' => (string) ($filtros['pequeno_grupo_id'] ?? ''),
                'regiao_id' => (string) ($filtros['regiao_id'] ?? ''),
                'tema_id' => (string) ($filtros['tema_id'] ?? ''),
                'de' => $filtros['de'] ?? '',
                'ate' => $filtros['ate'] ?? '',
                'realizada' => $filtros['realizada'] ?? '',
            ],
            'congregacoes' => $usuario->veTodasCongregacoes() ? Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']) : [],
            'grupos' => $this->opcoesDeGrupo($usuario, $congregacao),
            'regioes' => $this->opcoesDeRegiao($usuario, $congregacao),
            'temas' => PgTema::query()->where('congregacao_id', $congregacao)->latest('data')->limit(200)->get(['id', 'titulo'])
                ->map(fn (PgTema $t): array => ['value' => (string) $t->id, 'label' => $t->titulo])->all(),
        ]);
    }

    /** Oracao, observacao de presenca e lista de presentes seguem `vePedidosDeOracao`. */
    public function show(Request $request, PgReuniao $reuniao): Response
    {
        $grupo = $reuniao->grupo;
        abort_if($grupo === null, 404);
        $this->garantirGrupo($request, $grupo);

        $grupo->load(['regiao:id,nome', 'lideres.membro:id,nome']);
        $veOracao = $this->acesso->vePedidosDeOracao($request->user(), $grupo);

        if ($veOracao) {
            $reuniao->load(PgReuniao::COM_PRESENTES);
        }

        return inertia('Pg/Relatorio', [
            'grupo' => [
                'id' => $grupo->id,
                'nome' => $grupo->nome,
                'regiao' => $grupo->regiao?->nome,
                'lider' => $grupo->liderEm($reuniao->data->toDateString())?->membro?->nome,
            ],
            'reuniao' => [
                ...$reuniao->only(['id', 'realizada', 'crentes_maiores_12', 'crentes_menores_12', 'nao_crentes_maiores_12', 'nao_crentes_menores_12', 'total', 'obs_licao']),
                'data' => $reuniao->data->toDateString(),
                'motivo' => $reuniao->motivo_nao_realizada,
                'tema' => $reuniao->temaDoDia(),
                'obs_presenca' => $veOracao ? $reuniao->obs_presenca : null,
                'pedidos_oracao' => $veOracao ? $reuniao->pedidos_oracao : null,
                'presentes' => $veOracao ? $reuniao->nomesDosPresentes() : [],
            ],
            've_oracao' => $veOracao,
        ]);
    }
}
