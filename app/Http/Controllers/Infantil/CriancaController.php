<?php

namespace App\Http\Controllers\Infantil;

use App\Enums\StatusMembro;
use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\Crianca;
use App\Models\CriancaResponsavel;
use App\Models\Membro;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\ArquivoDoSistema;
use App\Services\GuardarAnexo;
use App\Services\Infantil\CadastroDeCriancas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CriancaController extends Controller
{
    private const CAMPOS_DE_SAUDE = ['alergias', 'medicamentos', 'necessidades_especiais', 'observacoes'];

    public function __construct(
        private readonly CadastroDeCriancas $cadastro,
        private readonly ArquivoDoSistema $arquivos,
        private readonly GuardarAnexo $anexos,
    ) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $filtro = (string) $request->query('filtro', '');
        $busca = trim((string) $request->query('busca', ''));

        return inertia('Infantil/Criancas', [
            'criancas' => Crianca::query()->visiveisPara($usuario)
                ->when($filtro === 'pendentes', fn (Builder $q) => $q->whereNull('consentimento_em'))
                ->when($filtro === 'sem-responsavel', fn (Builder $q) => $q->whereDoesntHave('responsaveis'))
                ->when($busca !== '', fn (Builder $q) => $q->where('nome', 'like', '%'.addcslashes($busca, '\\%_').'%'))
                ->withCount('responsaveis')
                ->orderBy('nome')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (Crianca $c): array => [
                    'id' => $c->id,
                    'nome' => $c->nome,
                    'data_nascimento' => $c->data_nascimento?->toDateString(),
                    'consentimento' => $c->completa(),
                    'responsaveis' => (int) $c->getAttribute('responsaveis_count'),
                ]),
            'filtros' => ['filtro' => $filtro, 'busca' => $busca],
            'pendentes' => Crianca::query()->visiveisPara($usuario)->whereNull('consentimento_em')->count(),
            'membros' => Membro::query()->visiveisPara($usuario)->where('status', StatusMembro::Ativo)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Membro $m): array => ['value' => (string) $m->id, 'label' => $m->nome])->all(),
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'congregacao_padrao' => $usuario->congregacao_id ?? Congregacao::sede()?->id,
        ]);
    }

    /** Cadastro minimo, para atendimento do dia. Sem campo de saude ate o consentimento. */
    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'nome' => ['required', 'string', 'max:255'],
            'data_nascimento' => ['required', 'date', 'before_or_equal:today'],
            'responsavel_nome' => ['required', 'string', 'max:255'],
            'responsavel_telefone' => ['required', 'string', 'max:20'],
            'parentesco' => ['nullable', 'string', 'max:40'],
        ]);

        $crianca = Crianca::create(array_intersect_key($dados, array_flip(['congregacao_id', 'nome', 'data_nascimento'])));
        $crianca->responsaveis()->create([
            'nome' => $dados['responsavel_nome'],
            'telefone' => $dados['responsavel_telefone'],
            'parentesco' => $dados['parentesco'] ?? null,
            'principal' => true,
            'pode_retirar' => true,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cadastro mínimo criado. Falta o consentimento.']);

        return back();
    }

    public function trazerFilhos(Request $request): RedirectResponse
    {
        $dados = $request->validate(['membro_id' => ['required', 'integer']]);
        /** @var Membro $membro */
        $membro = Membro::query()->visiveisPara($request->user())->findOrFail($dados['membro_id']);

        $criadas = $this->cadastro->trazerFilhos($membro);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$criadas} criança(s) trazida(s) da ficha."]);

        return back();
    }

    public function show(Request $request, Crianca $crianca): Response
    {
        $this->garantirAcesso($request, $crianca);

        activity('infantil')->performedOn($crianca)->log('Abriu a ficha da criança');

        $crianca->load(['responsaveis.membro:id,nome,celular', 'responsaveis.visitante:id,nome,celular']);

        return inertia('Infantil/Crianca', [
            'crianca' => [
                ...$crianca->only(['id', 'nome', 'sexo', 'autoriza_imagem', 'alergias', 'medicamentos', 'necessidades_especiais', 'observacoes']),
                'data_nascimento' => $crianca->data_nascimento?->toDateString(),
                'consentimento_em' => $crianca->consentimento_em?->toIso8601String(),
                'foto_url' => $crianca->autoriza_imagem ? $this->arquivos->url($crianca->foto) : null,
                'responsaveis' => $crianca->responsaveis->map(fn (CriancaResponsavel $r): array => [
                    'id' => $r->id,
                    'nome' => $r->nomeExibido(),
                    'telefone' => $r->telefoneExibido(),
                    'parentesco' => $r->parentesco,
                    'principal' => $r->principal,
                    'pode_retirar' => $r->pode_retirar,
                ])->all(),
            ],
            'membros' => Membro::query()->where('congregacao_id', $crianca->congregacao_id)->where('status', StatusMembro::Ativo)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Membro $m): array => ['value' => (string) $m->id, 'label' => $m->nome])->all(),
        ]);
    }

    public function update(Request $request, Crianca $crianca): RedirectResponse
    {
        $this->garantirAcesso($request, $crianca);

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'data_nascimento' => ['required', 'date', 'before_or_equal:today'],
            'sexo' => ['nullable', 'in:M,F'],
            'autoriza_imagem' => ['required', 'boolean'],
            'alergias' => ['nullable', 'string', 'max:2000'],
            'medicamentos' => ['nullable', 'string', 'max:2000'],
            'necessidades_especiais' => ['nullable', 'string', 'max:2000'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        unset($dados['foto']);

        // Art. 14: sem consentimento, nao se guarda dado de saude nem imagem.
        if (! $crianca->completa()) {
            $dados = array_diff_key($dados, array_flip([...self::CAMPOS_DE_SAUDE, 'autoriza_imagem']));
        }

        if ($crianca->completa() && ! $dados['autoriza_imagem'] && $crianca->foto !== null) {
            $this->arquivos->apagar($crianca->foto);
            $dados['foto'] = null;
        }

        if ($crianca->completa() && $dados['autoriza_imagem'] && $request->hasFile('foto')) {
            $this->arquivos->apagar($crianca->foto);
            $dados['foto'] = $this->anexos->guardar($request->file('foto'), 'criancas');
        }

        $crianca->update($dados);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cadastro atualizado.']);

        return back();
    }

    /** Termo em papel assinado por um responsavel, registrado por quem recebeu. */
    public function consentir(Request $request, Crianca $crianca): RedirectResponse
    {
        $this->garantirAcesso($request, $crianca);

        $dados = $request->validate(['responsavel_id' => ['required', 'integer', 'exists:crianca_responsaveis,id']]);
        abort_unless($crianca->responsaveis()->whereKey($dados['responsavel_id'])->exists(), 404);

        $crianca->update([
            'consentimento_em' => now(),
            'consentimento_por' => $request->user()->id,
            'consentimento_responsavel_id' => $dados['responsavel_id'],
        ]);

        activity('infantil')->performedOn($crianca)->withProperties(['responsavel_id' => $dados['responsavel_id']])->log('Registrou o consentimento');

        return back();
    }

    public function guardarResponsavel(Request $request, Crianca $crianca): RedirectResponse
    {
        $this->garantirAcesso($request, $crianca);

        $dados = $request->validate([
            'membro_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('membros', $crianca->congregacao_id)],
            'nome' => ['nullable', 'string', 'max:255', 'required_without:membro_id'],
            'telefone' => ['nullable', 'string', 'max:20', 'required_without:membro_id'],
            'parentesco' => ['nullable', 'string', 'max:40'],
            'principal' => ['boolean'],
            'pode_retirar' => ['boolean'],
        ]);

        if ($dados['principal'] ?? false) {
            $crianca->responsaveis()->update(['principal' => false]);
        }

        $crianca->responsaveis()->create($dados);

        return back();
    }

    public function atualizarResponsavel(Request $request, Crianca $crianca, CriancaResponsavel $responsavel): RedirectResponse
    {
        $this->garantirAcesso($request, $crianca);
        abort_if($responsavel->crianca_id !== $crianca->id, 404);

        $dados = $request->validate(['pode_retirar' => ['required', 'boolean'], 'principal' => ['required', 'boolean']]);

        if ($dados['principal']) {
            $crianca->responsaveis()->update(['principal' => false]);
        }

        $responsavel->update($dados);

        return back();
    }

    public function removerResponsavel(Request $request, Crianca $crianca, CriancaResponsavel $responsavel): RedirectResponse
    {
        $this->garantirAcesso($request, $crianca);
        abort_if($responsavel->crianca_id !== $crianca->id, 404);

        if ($crianca->responsaveis()->count() === 1) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'A criança precisa de pelo menos um responsável.']);

            return back();
        }

        $responsavel->delete();

        return back();
    }

    private function garantirAcesso(Request $request, Crianca $crianca): void
    {
        abort_unless(Crianca::query()->visiveisPara($request->user())->whereKey($crianca->id)->exists(), 403);
    }
}
