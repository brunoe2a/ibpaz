<?php

namespace App\Http\Controllers;

use App\Enums\Sexo;
use App\Enums\StatusCampanha;
use App\Http\Requests\CampanhaRequest;
use App\Jobs\ProcessarCampanha;
use App\Mail\CampanhaEmail;
use App\Models\Campanha;
use App\Models\CampanhaDestinatario;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\EbdClasse;
use App\Models\PequenoGrupo;
use App\Models\PgRegiao;
use App\Models\WhatsAppConexao;
use App\Services\PublicoDaComunicacao;
use App\Services\WhatsApp\AgendaDeEnvio;
use App\Support\Permissoes;
use App\Support\TextoRico;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CampanhaController extends Controller
{
    public function __construct(private readonly PublicoDaComunicacao $publico) {}

    public function index(Request $request): Response
    {
        $campanhas = Campanha::query()
            ->visiveisPara($request->user())
            ->withCount([
                'destinatarios as enviados_count' => fn ($q) => $q->where('status', 'enviado'),
                'destinatarios as falhas_count' => fn ($q) => $q->where('status', 'falhou'),
            ])
            ->latest()
            ->paginate(20)
            ->through(fn (Campanha $campanha): array => [
                'id' => $campanha->id,
                'assunto' => $campanha->assunto,
                'status_rotulo' => $campanha->status->rotulo(),
                'status_tom' => $campanha->status->tom(),
                'enviados_count' => $campanha->enviados_count,
                'falhas_count' => $campanha->falhas_count,
                'data' => ($campanha->iniciada_em ?? $campanha->agendada_para ?? $campanha->created_at)?->toIso8601String(),
            ]);

        return inertia('Comunicacao/Campanhas/Index', ['campanhas' => $campanhas]);
    }

    public function create(Request $request): Response
    {
        return inertia('Comunicacao/Campanhas/Form', [...$this->opcoes($request), 'campanha' => null]);
    }

    public function edit(Request $request, Campanha $campanha): Response|RedirectResponse
    {
        $this->garantirAcesso($request, $campanha);

        if (! $campanha->status->podeEditar()) {
            return redirect()->route('campanhas.show', $campanha);
        }

        return inertia('Comunicacao/Campanhas/Form', [
            ...$this->opcoes($request),
            'campanha' => $campanha->only(['id', 'canal', 'whatsapp_conexao_id', 'assunto', 'corpo', 'publico', 'congregacao_id']),
        ]);
    }

    public function show(Request $request, Campanha $campanha): Response
    {
        $this->garantirAcesso($request, $campanha);

        $totais = $campanha->destinatarios()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $resumo = $campanha->status->podeEditar()
            ? $this->publico->resumo($this->filtrosDa($campanha), $request->user(), $campanha->canal)
            : null;

        return inertia('Comunicacao/Campanhas/Show', [
            'campanha' => [
                ...$campanha->only(['id', 'canal', 'assunto', 'corpo']),
                'status' => $campanha->status->value,
                'status_rotulo' => $campanha->status->rotulo(),
                'status_tom' => $campanha->status->tom(),
                'agendada_para' => $campanha->agendada_para?->toIso8601String(),
                'pode_editar' => $campanha->status->podeEditar(),
            ],
            'totais' => $totais,
            'resumo' => $resumo,
            'dias_para_enviar' => $resumo !== null && $campanha->canal === 'whatsapp' ? AgendaDeEnvio::diasParaEnviar($resumo['recebem']) : null,
            'falhas' => $campanha->destinatarios()
                ->where('status', 'falhou')
                ->limit(50)
                ->get(['id', 'nome', 'erro']),
        ]);
    }

    public function store(CampanhaRequest $request): RedirectResponse
    {
        $campanha = Campanha::create([
            ...$this->dados($request),
            'status' => StatusCampanha::Rascunho,
            'criado_por' => $request->user()->id,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rascunho salvo.']);

        return redirect()->route('campanhas.show', $campanha);
    }

    public function update(CampanhaRequest $request, Campanha $campanha): RedirectResponse
    {
        $this->garantirAcesso($request, $campanha);
        abort_unless($campanha->status->podeEditar(), 422);

        $campanha->update($this->dados($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Campanha atualizada.']);

        return redirect()->route('campanhas.show', $campanha);
    }

    public function destroy(Request $request, Campanha $campanha): RedirectResponse
    {
        $this->garantirAcesso($request, $campanha);
        abort_unless($campanha->status === StatusCampanha::Rascunho, 422);

        $campanha->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rascunho removido.']);

        return redirect()->route('campanhas.index');
    }

    /** Contagem ao vivo enquanto a pessoa mexe nos filtros. */
    public function resumo(Request $request): JsonResponse
    {
        return response()->json($this->publico->resumo(
            (array) $request->input('publico', []),
            $request->user(),
            $request->input('canal') === 'whatsapp' ? 'whatsapp' : 'email',
        ));
    }

    public function enviarTeste(Request $request, Campanha $campanha): RedirectResponse
    {
        $this->garantirAcesso($request, $campanha);
        abort_unless($campanha->canal === 'email', 422);

        $amostra = new CampanhaDestinatario(['nome' => $request->user()->name, 'membro_id' => $request->user()->membro_id ?? 0]);
        $amostra->setRelation('campanha', $campanha);

        Mail::to($request->user()->email)->send(new CampanhaEmail($amostra));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Teste enviado para {$request->user()->email}."]);

        return back();
    }

    /** Agora ou na data escolhida. A segunda opcao so vale para o futuro. */
    public function disparar(Request $request, Campanha $campanha): RedirectResponse
    {
        $this->garantirAcesso($request, $campanha);

        $dados = $request->validate(['agendada_para' => ['nullable', 'date', 'after:now']]);

        if (! $campanha->status->podeEditar()) {
            throw ValidationException::withMessages(['agendada_para' => 'Esta campanha já foi enviada.']);
        }

        $campanha->update([
            'status' => StatusCampanha::Agendada,
            'agendada_para' => $dados['agendada_para'] ?? now(),
            'enviado_por' => $request->user()->id,
        ]);

        if (($dados['agendada_para'] ?? null) === null) {
            ProcessarCampanha::dispatch($campanha->id);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Campanha a caminho.']);

        return back();
    }

    /** O que ja saiu, saiu. O que esta pendente nao sai mais. */
    public function interromper(Request $request, Campanha $campanha): RedirectResponse
    {
        $this->garantirAcesso($request, $campanha);

        if (in_array($campanha->status, [StatusCampanha::Agendada, StatusCampanha::Enviando], true)) {
            $campanha->update(['status' => StatusCampanha::Cancelada, 'concluida_em' => now()]);
            $campanha->destinatarios()->where('status', 'pendente')->update(['status' => 'ignorado', 'motivo' => 'interrompida']);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => 'Campanha interrompida.']);

        return back();
    }

    /** @return array<string, mixed> */
    private function dados(CampanhaRequest $request): array
    {
        $dados = $request->validated();
        $porWhatsApp = $dados['canal'] === 'whatsapp';
        $corpo = $porWhatsApp ? trim(strip_tags($dados['corpo'])) : TextoRico::limpar($dados['corpo']);

        if (blank($corpo)) {
            throw ValidationException::withMessages(['corpo' => 'Escreva a mensagem.']);
        }

        return [
            'canal' => $dados['canal'],
            'whatsapp_conexao_id' => $porWhatsApp ? $dados['whatsapp_conexao_id'] : null,
            'assunto' => $dados['assunto'],
            'corpo' => $corpo,
            'publico' => $dados['publico'],
            'congregacao_id' => $request->user()->veTodasCongregacoes()
                ? ($dados['publico']['congregacao_id'] ?? null)
                : $request->user()->congregacao_id,
        ];
    }

    /** @return array<string, mixed> */
    private function filtrosDa(Campanha $campanha): array
    {
        return $campanha->congregacao_id === null
            ? $campanha->publico
            : [...$campanha->publico, 'congregacao_id' => $campanha->congregacao_id];
    }

    /** @return array<string, mixed> */
    private function opcoes(Request $request): array
    {
        $usuario = $request->user();
        $lider = $usuario->hasRole(Permissoes::PAPEL_LIDER_DEPARTAMENTO);

        return [
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'departamentos' => Departamento::query()
                ->visiveisPara($usuario)
                ->when($lider, fn ($consulta) => $consulta->whereIn('id', $this->publico->departamentosDoLider($usuario)))
                ->orderBy('nome')
                ->get(['id', 'nome'])
                ->map(fn (Departamento $d): array => ['value' => (string) $d->id, 'label' => $d->nome])
                ->all(),
            'pgs' => PequenoGrupo::query()->visiveisPara($usuario)->emAtividade()->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (PequenoGrupo $p): array => ['value' => (string) $p->id, 'label' => $p->nome])->all(),
            'regioes_pg' => PgRegiao::query()
                ->whereHas('rede', fn ($q) => $q->when(! $usuario->veTodasCongregacoes(), fn ($r) => $r->where('congregacao_id', $usuario->congregacao_id)))
                ->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (PgRegiao $r): array => ['value' => (string) $r->id, 'label' => $r->nome])->all(),
            'classes_ebd' => EbdClasse::query()->visiveisPara($usuario)->where('ativa', true)->orderBy('ordem')->get(['id', 'nome'])
                ->map(fn (EbdClasse $c): array => ['value' => (string) $c->id, 'label' => $c->nome])->all(),
            'sexos' => Sexo::paraSelect(),
            'somente_departamento' => $lider,
            'conexoes' => WhatsAppConexao::query()
                ->where('ativa', true)
                ->orderByDesc('padrao')
                ->get(['id', 'nome', 'estado', 'padrao'])
                ->map(fn (WhatsAppConexao $c): array => ['value' => (string) $c->id, 'label' => $c->nome])
                ->all(),
        ];
    }

    private function garantirAcesso(Request $request, Campanha $campanha): void
    {
        abort_unless(Campanha::query()->visiveisPara($request->user())->whereKey($campanha->id)->exists(), 403);
    }
}
