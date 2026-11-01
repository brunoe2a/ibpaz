<?php

namespace App\Http\Controllers\Pg;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pg\Concerns\RecorteDoPg;
use App\Models\Congregacao;
use App\Models\PgLider;
use App\Models\PgParticipante;
use App\Models\PgPresenca;
use App\Services\Pg\AcessoAoPg;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Quem esta nos PGs, olhando de cima. Telefone e ficha continuam na tela de cada modulo. */
class PessoasController extends Controller
{
    use RecorteDoPg;

    public function __construct(private readonly AcessoAoPg $acesso) {}

    public function participantes(Request $request): Response
    {
        $this->garantirRecorte($request);
        $usuario = $request->user();
        $congregacao = $this->congregacaoDaTela($request);
        $filtros = $request->validate([
            'busca' => ['nullable', 'string', 'max:255'],
            'pequeno_grupo_id' => ['nullable', 'integer'],
        ]);
        $busca = trim((string) ($filtros['busca'] ?? ''));
        $veObservacao = $this->acesso->filtroDeOracao($usuario);
        $hoje = now('America/Cuiaba')->toDateString();

        $ultimaReuniao = PgPresenca::query()
            ->join('pg_reunioes', 'pg_reunioes.id', '=', 'pg_presencas.reuniao_id')
            ->whereColumn('pg_presencas.participante_id', 'pg_participantes.id')
            ->where('pg_reunioes.realizada', true)
            ->selectRaw('MAX(pg_reunioes.data)');

        $participantes = PgParticipante::query()
            ->select('pg_participantes.*')
            ->selectSub($ultimaReuniao, 'ultima_reuniao')
            ->leftJoin('membros', fn ($j) => $j->on('membros.id', '=', 'pg_participantes.membro_id')->whereNull('membros.deleted_at'))
            ->leftJoin('visitantes', fn ($j) => $j->on('visitantes.id', '=', 'pg_participantes.visitante_id')->whereNull('visitantes.deleted_at'))
            ->whereNull('pg_participantes.saida')
            ->whereIn('pg_participantes.pequeno_grupo_id', $this->gruposDaTela($usuario, $congregacao)->select('id'))
            ->when($filtros['pequeno_grupo_id'] ?? null, fn (Builder $q, $id) => $q->where('pg_participantes.pequeno_grupo_id', $id))
            ->when($busca !== '', function (Builder $q) use ($busca): void {
                $padrao = $this->padraoDeBusca($busca);

                $q->where(fn (Builder $b) => $b->where('membros.nome', 'like', $padrao)->orWhere('visitantes.nome', 'like', $padrao));
            })
            ->with(['grupo.regiao:id,nome', 'membro:id,nome', 'visitante:id,nome'])
            ->orderByRaw('COALESCE(membros.nome, visitantes.nome)')
            ->paginate(50)
            ->withQueryString()
            ->through(function (PgParticipante $p) use ($veObservacao, $hoje): array {
                // Vem do subselect, fora dos casts: o SQLite devolve data com hora.
                $ultima = substr((string) $p->getAttribute('ultima_reuniao'), 0, 10) ?: null;
                $grupo = $p->grupo;

                return [
                    'id' => $p->id,
                    'nome' => $p->pessoaNome(),
                    'tipo' => $p->membro_id !== null ? 'Membro' : 'Visitante',
                    'pg' => $grupo === null ? null : ['id' => $grupo->id, 'nome' => $grupo->nome],
                    'entrada' => $p->entrada->toDateString(),
                    'ultima_reuniao' => $ultima,
                    'ausente' => $p->sumiu($ultima, $hoje),
                    've_observacao' => $grupo !== null && $veObservacao($grupo),
                    'observacoes' => $grupo !== null && $veObservacao($grupo) ? $p->observacoes : null,
                ];
            });

        return inertia('Pg/Participantes', [
            'participantes' => $participantes,
            'filtros' => [
                'busca' => $busca,
                'congregacao_id' => (string) ($congregacao ?? ''),
                'pequeno_grupo_id' => (string) ($filtros['pequeno_grupo_id'] ?? ''),
            ],
            'congregacoes' => $usuario->veTodasCongregacoes() ? Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']) : [],
            'grupos' => $this->opcoesDeGrupo($usuario, $congregacao),
            'dias_sem_reuniao' => PgParticipante::DIAS_SEM_REUNIAO,
        ]);
    }

    public function guardarObservacao(Request $request, PgParticipante $participante): RedirectResponse
    {
        $grupo = $participante->grupo;
        abort_if($grupo === null, 404);
        $this->garantirGrupo($request, $grupo);
        abort_unless($this->acesso->vePedidosDeOracao($request->user(), $grupo), 403);

        $participante->update($request->validate(['observacoes' => ['nullable', 'string', 'max:255']]));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Observação salva.']);

        return back();
    }

    public function lideres(Request $request): Response
    {
        $this->garantirRecorte($request);
        $usuario = $request->user();
        $congregacao = $this->congregacaoDaTela($request);
        $filtros = $request->validate([
            'busca' => ['nullable', 'string', 'max:255'],
            'pequeno_grupo_id' => ['nullable', 'integer'],
            'regiao_id' => ['nullable', 'integer'],
        ]);
        $busca = trim((string) ($filtros['busca'] ?? ''));

        $lideres = PgLider::query()
            ->select('pg_lideres.*')
            ->join('membros', fn ($j) => $j->on('membros.id', '=', 'pg_lideres.membro_id')->whereNull('membros.deleted_at'))
            ->whereNull('pg_lideres.fim')
            ->whereIn('pg_lideres.pequeno_grupo_id', $this->gruposDaTela($usuario, $congregacao)
                ->when($filtros['regiao_id'] ?? null, fn (Builder $g, $id) => $g->where('regiao_id', $id))
                ->select('id'))
            ->when($filtros['pequeno_grupo_id'] ?? null, fn (Builder $q, $id) => $q->where('pg_lideres.pequeno_grupo_id', $id))
            ->when($busca !== '', fn (Builder $q) => $q->where('membros.nome', 'like', $this->padraoDeBusca($busca)))
            ->with(['grupo.regiao:id,nome', 'membro:id,nome'])
            ->orderBy('membros.nome')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (PgLider $l): array => [
                'id' => $l->id,
                'nome' => $l->membro?->nome,
                'papel' => PgLider::PAPEIS[$l->papel],
                'pg' => $l->grupo === null ? null : ['id' => $l->grupo->id, 'nome' => $l->grupo->nome],
                'regiao' => $l->grupo?->regiao?->nome,
                'inicio' => $l->inicio->toDateString(),
            ]);

        return inertia('Pg/Lideres', [
            'lideres' => $lideres,
            'filtros' => [
                'busca' => $busca,
                'congregacao_id' => (string) ($congregacao ?? ''),
                'pequeno_grupo_id' => (string) ($filtros['pequeno_grupo_id'] ?? ''),
                'regiao_id' => (string) ($filtros['regiao_id'] ?? ''),
            ],
            'congregacoes' => $usuario->veTodasCongregacoes() ? Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']) : [],
            'grupos' => $this->opcoesDeGrupo($usuario, $congregacao),
            'regioes' => $this->opcoesDeRegiao($usuario, $congregacao),
        ]);
    }
}
