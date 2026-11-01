<?php

namespace App\Http\Controllers;

use App\Enums\OrigemVinculoFoto;
use App\Enums\StatusVinculoFoto;
use App\Http\Controllers\Gabinete\SecretariaGabineteController;
use App\Models\AlbumFoto;
use App\Models\Contribuicao;
use App\Models\ContribuicaoConfiguracao;
use App\Models\EbdClasseProfessor;
use App\Models\EbdMatricula;
use App\Models\GabineteAgendamento;
use App\Models\Membro;
use App\Models\PgLider;
use App\Models\PgParticipante;
use App\Models\PgRegiao;
use App\Models\PgTema;
use App\Models\Tarefa;
use App\Services\ArquivoDoSistema;
use App\Services\FotosDoAlbum;
use App\Services\Infantil\FilhosDoMembro;
use App\Services\MuralDoUsuario;
use App\Services\ReconhecimentoFacial;
use App\Services\VidaDoMembro;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portal do membro. A ficha vem sempre do usuário logado (middleware
 * `membro.vinculado`), então não há id de membro em nenhuma rota daqui.
 */
class PortalMembroController extends Controller
{
    public function __construct(
        private readonly VidaDoMembro $vida,
        private readonly FotosDoAlbum $fotos,
        private readonly ReconhecimentoFacial $reconhecimento,
        private readonly ArquivoDoSistema $arquivos,
        private readonly MuralDoUsuario $mural,
        private readonly FilhosDoMembro $filhos,
    ) {}

    public function index(Request $request): Response
    {
        $membro = $this->fichaDe($request);
        $membro->load('congregacao:id,nome');

        return Inertia::render('Portal/Index', [
            'membro' => [
                'nome' => $membro->nome,
                'foto_url' => $this->arquivos->url($membro->foto),
                'congregacao_nome' => $membro->congregacao?->nome,
                'status_rotulo' => $membro->status->rotulo(),
                'status_tom' => $membro->status->tom(),
            ],
            'recados' => $this->mural->recados($request->user(), 5),
            'comunicacoes' => [
                'email' => $membro->email_optout_em === null,
                'whatsapp' => $membro->whatsapp_optout_em === null,
            ],
            'agenda' => $this->vida->agenda($membro),
            'tarefas' => $this->tarefasDe($request),
            'contribuir' => $this->contribuir($membro),
            'filhos' => $this->filhos->resumo($membro),
            'ebd' => $this->ebd($membro),
            'pg' => $this->pg($membro),
            'gabinete' => [
                'pastores' => SecretariaGabineteController::pastores(),
                'categorias' => collect(GabineteAgendamento::CATEGORIAS)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
                'meus' => array_values(GabineteAgendamento::query()
                    ->select(['id', 'pastor_id', 'membro_id', 'inicio_em', 'status'])
                    ->where('membro_id', $membro->id)
                    ->where('inicio_em', '>=', now()->subDay())
                    ->with('pastor:id,name')
                    ->orderBy('inicio_em')
                    ->get()
                    ->map(fn (GabineteAgendamento $a): array => [
                        'id' => $a->id,
                        'inicio' => $a->inicio_em->setTimezone('America/Cuiaba')->toIso8601String(),
                        'pastor' => $a->pastor?->name,
                        'status' => $a->status,
                        'status_rotulo' => GabineteAgendamento::STATUS[$a->status],
                    ])
                    ->all()),
            ],
            'departamentos' => $this->vida->departamentos($membro),
            'compromissos' => $this->vida->compromissos($membro),
            'eventos' => $this->vida->eventos($membro),
            'escalas' => $this->vida->escalas($membro),
            'fotos' => $this->vida->fotos($membro),
            'reconhecimento' => [
                'autorizado' => $membro->consentimento_facial_em !== null,
                'autorizado_em' => $membro->consentimento_facial_em?->format('Y-m-d'),
                'pode_autorizar' => $membro->ehAdulto(),
            ],
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function tarefasDe(Request $request): array
    {
        return array_values(Tarefa::query()
            ->where('responsavel_id', $request->user()->id)
            ->abertas()
            ->orderBy('prazo')
            ->limit(20)
            ->get(['id', 'titulo', 'prazo'])
            ->map(fn (Tarefa $tarefa): array => [
                'id' => $tarefa->id,
                'titulo' => $tarefa->titulo,
                'prazo' => $tarefa->prazo?->format('Y-m-d'),
            ])
            ->all());
    }

    /** @return array<string, mixed> */
    private function pg(Membro $membro): array
    {
        $hoje = now('America/Cuiaba')->toDateString();

        return [
            'meus' => array_values(PgParticipante::query()->where('membro_id', $membro->id)->whereNull('saida')
                ->whereHas('grupo', fn ($q) => $q->where('status', '!=', 'encerrado'))
                ->with('grupo.lideres.membro:id,nome')
                ->get()
                ->map(fn (PgParticipante $p): array => [
                    'id' => $p->pequeno_grupo_id,
                    'nome' => $p->grupo?->nome,
                    'dia_semana' => $p->grupo?->dia_semana,
                    'horario' => $p->grupo?->horario,
                    'endereco' => $p->grupo?->endereco,
                    'cidade' => $p->grupo?->cidade,
                    'lider' => $p->grupo?->liderTitular()?->membro?->nome,
                    'tema' => $p->grupo === null ? null : PgTema::query()->where('congregacao_id', $p->grupo->congregacao_id)->whereDate('data', '<=', $hoje)->latest('data')->value('titulo'),
                ])->all()),
            'lidero' => array_values(PgLider::query()->where('membro_id', $membro->id)->whereNull('fim')->with('grupo:id,nome')->get()
                ->map(fn (PgLider $l): array => ['id' => $l->pequeno_grupo_id, 'nome' => $l->grupo?->nome, 'papel' => PgLider::PAPEIS[$l->papel]])->all()),
            'supervisiono' => array_values(PgRegiao::query()
                ->where('supervisor_membro_id', $membro->id)
                ->orWhereHas('rede', fn ($q) => $q->where('coordenador_membro_id', $membro->id))
                ->get(['id', 'nome'])
                ->map(fn (PgRegiao $r): array => $r->only(['id', 'nome']))
                ->all()),
        ];
    }

    /** @return array<string, mixed> */
    private function ebd(Membro $membro): array
    {
        return [
            'minhas_classes' => array_values(EbdClasseProfessor::query()
                ->where('membro_id', $membro->id)
                ->whereHas('periodo', fn ($q) => $q->where('status', 'ativo'))
                ->with('classe:id,nome')
                ->get()
                ->map(fn (EbdClasseProfessor $p): array => ['id' => $p->classe_id, 'nome' => $p->classe?->nome, 'papel' => $p->papel])
                ->all()),
            'minha_turma' => array_values(EbdMatricula::query()
                ->where('membro_id', $membro->id)
                ->where('status', 'ativa')
                ->whereHas('periodo', fn ($q) => $q->where('status', 'ativo'))
                ->with(['classe:id,nome', 'presencas:id,matricula_id,status'])
                ->get()
                ->map(fn (EbdMatricula $m): array => [
                    'classe' => $m->classe?->nome,
                    'professor' => EbdClasseProfessor::query()->where('classe_id', $m->classe_id)->where('periodo_id', $m->periodo_id)->where('papel', 'titular')->with('membro:id,nome')->first()?->membro?->nome,
                    'percentual' => $m->percentual(),
                ])
                ->all()),
        ];
    }

    /** @return array<string, mixed> */
    private function contribuir(Membro $membro): array
    {
        $configuracao = ContribuicaoConfiguracao::atual();

        return [
            'tipos' => $configuracao->tiposOferecidos(),
            'minimo' => (float) $configuracao->valor_minimo,
            'maximo' => (float) $configuracao->valor_maximo,
            'lembrete' => (bool) $membro->lembrete_contribuicao,
            'historico' => array_values(Contribuicao::query()
                ->validas()
                ->where('membro_id', $membro->id)
                ->with('tipo:id,nome')
                ->latest('data')
                ->limit(120)
                ->get()
                ->map(fn (Contribuicao $c): array => [
                    'id' => $c->id,
                    'data' => $c->data->toDateString(),
                    'tipo' => $c->tipo?->nome,
                    'valor' => $c->valor,
                ])
                ->all()),
        ];
    }

    public function comunicacoes(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'email' => ['required', 'boolean'],
            'whatsapp' => ['required', 'boolean'],
        ]);

        $membro = $this->fichaDe($request);

        $membro->forceFill([
            'email_optout_em' => $dados['email'] ? null : ($membro->email_optout_em ?? now()),
            'whatsapp_optout_em' => $dados['whatsapp'] ? null : ($membro->whatsapp_optout_em ?? now()),
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Preferências salvas.']);

        return back();
    }

    public function arquivo(Request $request, AlbumFoto $foto, string $tamanho): StreamedResponse
    {
        $this->garantirQueEstaNaFoto($request, $foto);

        return $this->fotos->responder($foto, $tamanho, false);
    }

    /**
     * "Não sou eu": a foto sai do portal e o reconhecimento não sugere de novo.
     * A foto em si continua no álbum, porque quem responde por ela é a equipe.
     */
    public function naoSouEu(Request $request, AlbumFoto $foto): RedirectResponse
    {
        $this->garantirQueEstaNaFoto($request, $foto);

        $foto->vinculos()
            ->where('membro_id', $request->user()->membro_id)
            ->update([
                'status' => StatusVinculoFoto::Recusado->value,
                'revisado_por' => $request->user()->id,
                'revisado_em' => now(),
            ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'A foto saiu do seu portal.']);

        return back();
    }

    /** Menor pode retirar a autorização, mas dar é com o responsável, na secretaria. */
    public function reconhecimentoFacial(Request $request): RedirectResponse
    {
        $membro = $this->fichaDe($request);

        $dados = $request->validate(['autorizado' => ['required', 'boolean']]);

        if (! $dados['autorizado']) {
            $this->reconhecimento->revogarConsentimento($membro, $request->user());

            Inertia::flash('toast', ['type' => 'success', 'message' => 'Autorização retirada. Seus dados de reconhecimento foram apagados.']);

            return back();
        }

        abort_unless($membro->ehAdulto(), 403);

        $this->reconhecimento->registrarConsentimento($membro, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Autorização registrada.']);

        return back();
    }

    private function fichaDe(Request $request): Membro
    {
        /** @var Membro $membro */
        $membro = $request->user()->membro;

        return $membro;
    }

    /** Sugestão ainda não revisada não dá acesso: pode ser outra pessoa na foto. */
    private function garantirQueEstaNaFoto(Request $request, AlbumFoto $foto): void
    {
        $estaNaFoto = $foto->vinculos()
            ->where('membro_id', $request->user()->membro_id)
            ->where('status', StatusVinculoFoto::Confirmado->value)
            ->whereIn('origem', [OrigemVinculoFoto::Facial->value, OrigemVinculoFoto::Manual->value])
            ->exists();

        abort_unless($estaNaFoto, 404);
    }
}
