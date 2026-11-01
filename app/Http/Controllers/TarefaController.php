<?php

namespace App\Http\Controllers;

use App\Enums\StatusTarefa;
use App\Models\ChamadoManutencao;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\Tarefa;
use App\Models\TarefaAnexo;
use App\Models\TarefaComentario;
use App\Models\TarefaItem;
use App\Models\TarefaMovimento;
use App\Models\User;
use App\Models\Visitante;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\ArquivoDoSistema;
use App\Services\ConcluirTarefa;
use App\Services\RecodificadorDeImagem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TarefaController extends Controller
{
    /** O que pode virar origem de tarefa. A chave vem da tela, a classe nunca. */
    private const ORIGENS = ['visitante' => Visitante::class, 'chamado' => ChamadoManutencao::class];

    public function __construct(
        private readonly ArquivoDoSistema $arquivos,
        private readonly ConcluirTarefa $conclusao,
        private readonly RecodificadorDeImagem $recodificador,
    ) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $filtros = [
            'busca' => (string) $request->query('busca', ''),
            'visao' => $request->query('visao') === 'quadro' ? 'quadro' : 'lista',
            'minhas' => $request->boolean('minhas') ? '1' : '',
            'status' => (string) $request->query('status', ''),
        ];

        $base = fn (): Builder => Tarefa::query()->visiveisPara($usuario);
        $hoje = now('America/Cuiaba');

        $tarefas = $base()
            ->with(['responsavel:id,name', 'departamento:id,nome'])
            ->when($filtros['busca'] !== '', fn (Builder $q) => $q->where('titulo', 'like', '%'.addcslashes($filtros['busca'], '\\%_').'%'))
            ->when($filtros['minhas'] === '1', fn (Builder $q) => $q->where('responsavel_id', $usuario->id))
            ->when($filtros['status'] !== '', fn (Builder $q) => $q->where('status', $filtros['status']))
            ->when($filtros['visao'] === 'quadro' && $filtros['status'] === '', fn (Builder $q) => $q->where('status', '!=', StatusTarefa::Cancelada))
            ->orderByRaw('CASE WHEN prazo IS NULL THEN 1 ELSE 0 END')
            ->orderBy('prazo')
            ->limit(200)
            ->get();

        return inertia('Tarefas/Index', [
            'tarefas' => array_values($tarefas->map(fn (Tarefa $tarefa): array => $this->resumo($tarefa))->all()),
            'filtros' => $filtros,
            'estatisticas' => [
                'minhas' => $base()->abertas()->where('responsavel_id', $usuario->id)->count(),
                'atrasadas' => $base()->abertas()->whereDate('prazo', '<', $hoje->toDateString())->count(),
                'semana' => $base()->abertas()->whereBetween('prazo', [$hoje->toDateString(), $hoje->copy()->addDays(7)->toDateString()])->count(),
                'concluidas_no_mes' => $base()->where('status', StatusTarefa::Concluida)->where('concluida_em', '>=', $hoje->copy()->startOfMonth()->utc())->count(),
            ],
            'opcoes' => $this->opcoes($request),
            'nova' => $this->pedidoDeNovaTarefa($request),
            'colunas' => StatusTarefa::paraSelect(),
        ]);
    }

    public function show(Request $request, Tarefa $tarefa): Response
    {
        $this->garantirAcesso($request, $tarefa);

        $tarefa->load([
            'responsavel:id,name', 'autor:id,name', 'departamento:id,nome', 'itens', 'anexos',
            'comentarios.autor:id,name', 'movimentos.autor:id,name',
        ]);

        return inertia('Tarefas/Show', [
            'tarefa' => [
                ...$this->resumo($tarefa),
                'descricao' => $tarefa->descricao,
                'tipo' => $tarefa->tipo,
                'prioridade' => $tarefa->prioridade,
                'responsavel_id' => $tarefa->responsavel_id,
                'autor_nome' => $tarefa->autor?->name,
                'pode_editar' => $this->podeEditar($request, $tarefa),
                'origem_url' => $this->urlDaOrigem($tarefa),
                'itens' => $tarefa->itens->map(fn (TarefaItem $item): array => $item->only(['id', 'descricao', 'feito']))->all(),
                'anexos' => $tarefa->anexos->map(fn (TarefaAnexo $anexo): array => $anexo->only(['id', 'nome_original']))->all(),
            ],
            'historico' => array_values($tarefa->comentarios
                ->map(fn (TarefaComentario $comentario): array => [
                    'chave' => "c{$comentario->id}",
                    'titulo' => $comentario->autor->name ?? 'Usuário removido',
                    'texto' => $comentario->texto,
                    'data' => $comentario->created_at?->toIso8601String(),
                ])
                ->concat($tarefa->movimentos->map(fn (TarefaMovimento $movimento): array => [
                    'chave' => "m{$movimento->id}",
                    'titulo' => ($movimento->autor->name ?? 'Sistema').' mudou para '.StatusTarefa::from($movimento->status_novo)->rotulo(),
                    'texto' => null,
                    'data' => $movimento->created_at?->toIso8601String(),
                ]))
                ->sortByDesc('data')
                ->all()),
            'opcoes' => $this->opcoes($request),
            'colunas' => StatusTarefa::paraSelect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $this->validar($request);
        $origem = $this->origemDoPedido($request);

        $tarefa = Tarefa::create([
            ...$dados,
            'status' => StatusTarefa::AFazer,
            'criado_por' => $request->user()->id,
            'origem_type' => $origem?->getMorphClass(),
            'origem_id' => $origem?->getKey(),
            'serie_id' => $this->conclusao->criarSerie($request->input('recorrencia')),
        ]);

        $tarefa->movimentos()->create(['status_novo' => StatusTarefa::AFazer->value, 'autor_id' => $request->user()->id]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tarefa criada.']);

        return redirect()->route('tarefas.show', $tarefa);
    }

    public function update(Request $request, Tarefa $tarefa): RedirectResponse
    {
        $this->garantirEdicao($request, $tarefa);

        $tarefa->update($this->validar($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tarefa atualizada.']);

        return back();
    }

    public function mudarStatus(Request $request, Tarefa $tarefa): RedirectResponse
    {
        $this->garantirEdicao($request, $tarefa);

        $dados = $request->validate(['status' => ['required', Rule::enum(StatusTarefa::class)]]);

        $this->conclusao->mudarStatus($tarefa, StatusTarefa::from($dados['status']), $request->user());

        return back();
    }

    public function guardarItem(Request $request, Tarefa $tarefa): RedirectResponse
    {
        $this->garantirEdicao($request, $tarefa);

        $dados = $request->validate(['descricao' => ['required', 'string', 'max:255']]);
        $tarefa->itens()->create([...$dados, 'ordem' => $tarefa->itens()->count()]);

        return back();
    }

    public function alternarItem(Request $request, Tarefa $tarefa, TarefaItem $item): RedirectResponse
    {
        $this->garantirEdicao($request, $tarefa);
        abort_if($item->tarefa_id !== $tarefa->id, 404);

        $item->update(['feito' => ! $item->feito]);

        return back();
    }

    public function removerItem(Request $request, Tarefa $tarefa, TarefaItem $item): RedirectResponse
    {
        $this->garantirEdicao($request, $tarefa);
        abort_if($item->tarefa_id !== $tarefa->id, 404);

        $item->delete();

        return back();
    }

    public function comentar(Request $request, Tarefa $tarefa): RedirectResponse
    {
        $this->garantirAcesso($request, $tarefa);

        $dados = $request->validate(['texto' => ['required', 'string', 'max:5000']]);
        $tarefa->comentarios()->create([...$dados, 'autor_id' => $request->user()->id]);

        return back();
    }

    public function anexar(Request $request, Tarefa $tarefa): RedirectResponse
    {
        $this->garantirEdicao($request, $tarefa);

        if ($tarefa->anexos()->count() >= 6) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Cada tarefa aceita até 6 anexos.']);

            return back();
        }

        $request->validate(['arquivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240']]);

        $arquivo = $request->file('arquivo');
        $caminho = $this->guardarAnexo($arquivo);

        if ($caminho === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Não foi possível guardar o arquivo.']);

            return back();
        }

        $tarefa->anexos()->create([
            'caminho' => $caminho,
            'nome_original' => mb_substr($arquivo->getClientOriginalName(), 0, 255),
            'enviado_por' => $request->user()->id,
        ]);

        return back();
    }

    public function baixarAnexo(Request $request, Tarefa $tarefa, TarefaAnexo $anexo): StreamedResponse
    {
        $this->garantirAcesso($request, $tarefa);
        abort_if($anexo->tarefa_id !== $tarefa->id, 404);

        return Storage::download($anexo->caminho, $anexo->nome_original);
    }

    public function removerAnexo(Request $request, Tarefa $tarefa, TarefaAnexo $anexo): RedirectResponse
    {
        $this->garantirEdicao($request, $tarefa);
        abort_if($anexo->tarefa_id !== $tarefa->id, 404);

        $this->arquivos->apagar($anexo->caminho);
        $anexo->delete();

        return back();
    }

    public function destroy(Request $request, Tarefa $tarefa): RedirectResponse
    {
        $this->garantirAcesso($request, $tarefa);
        abort_unless($tarefa->criado_por === $request->user()->id || $request->user()->can('tarefas.deletar'), 403);

        $tarefa->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tarefa removida.']);

        return redirect()->route('tarefas.index');
    }

    /** Imagem e regravada antes de ir para o disco: so os pixels sobrevivem. */
    private function guardarAnexo(UploadedFile $arquivo): ?string
    {
        if ($arquivo->getMimeType() === 'application/pdf') {
            return $this->arquivos->guardar($arquivo, 'tarefas');
        }

        $imagem = $this->recodificador->recodificar($arquivo->getRealPath(), 1600, 82);

        if ($imagem === null) {
            return null;
        }

        $caminho = trim((string) config('ibpaz.storage.prefixo'), '/').'/tarefas/'.Str::uuid()->toString().'.jpg';

        return Storage::put($caminho, $imagem['bytes']) ? $caminho : null;
    }

    /** @return array<string, mixed> */
    private function validar(Request $request): array
    {
        $congregacao = $request->integer('congregacao_id');

        return $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'titulo' => ['required', 'string', 'max:255'],
            'descricao' => ['nullable', 'string', 'max:5000'],
            'tipo' => ['required', Rule::in(array_keys(Tarefa::TIPOS))],
            'prioridade' => ['required', Rule::in(array_keys(Tarefa::PRIORIDADES))],
            'prazo' => ['nullable', 'date'],
            'responsavel_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where(fn ($q) => $q
                    ->where('ativo', true)
                    ->where(fn ($conta) => $conta->whereNull('congregacao_id')->orWhere('congregacao_id', $congregacao))),
            ],
            'departamento_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('departamentos', $congregacao)],
        ]);
    }

    /** @return array<string, mixed> */
    private function resumo(Tarefa $tarefa): array
    {
        return [
            'id' => $tarefa->id,
            'titulo' => $tarefa->titulo,
            'status' => $tarefa->status->value,
            'status_rotulo' => $tarefa->status->rotulo(),
            'status_tom' => $tarefa->status->tom(),
            'prioridade_rotulo' => Tarefa::PRIORIDADES[$tarefa->prioridade] ?? $tarefa->prioridade,
            'prazo' => $tarefa->prazo?->format('Y-m-d'),
            'atrasada' => $tarefa->atrasada(),
            'responsavel_nome' => $tarefa->responsavel?->name,
            'departamento_nome' => $tarefa->departamento?->nome,
            'congregacao_id' => $tarefa->congregacao_id,
            'departamento_id' => $tarefa->departamento_id,
        ];
    }

    /** @return array<string, mixed> */
    private function opcoes(Request $request): array
    {
        $usuario = $request->user();

        return [
            'tipos' => collect(Tarefa::TIPOS)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
            'prioridades' => collect(Tarefa::PRIORIDADES)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'congregacao_padrao' => $usuario->congregacao_id ?? Congregacao::sede()?->id,
            'responsaveis' => User::query()
                ->where('ativo', true)
                ->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->where(fn (Builder $a) => $a
                    ->whereNull('congregacao_id')->orWhere('congregacao_id', $usuario->congregacao_id)))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $u): array => ['value' => (string) $u->id, 'label' => $u->name])
                ->all(),
            'departamentos' => Departamento::query()->visiveisPara($usuario)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Departamento $d): array => ['value' => (string) $d->id, 'label' => $d->nome])
                ->all(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function pedidoDeNovaTarefa(Request $request): ?array
    {
        if (! $request->filled('origem_tipo')) {
            return null;
        }

        $origem = $this->origemDoPedido($request);

        return $origem === null ? null : [
            'origem_tipo' => $request->query('origem_tipo'),
            'origem_id' => $origem->getKey(),
            'titulo' => $origem instanceof Visitante ? "Falar com {$origem->nome}" : (string) $origem->getAttribute('titulo'),
            'congregacao_id' => $origem->getAttribute('congregacao_id'),
        ];
    }

    /** A origem passa pelo escopo da congregacao: id alheio nao vira link. */
    private function origemDoPedido(Request $request): Visitante|ChamadoManutencao|null
    {
        $modelo = self::ORIGENS[(string) $request->input('origem_tipo')] ?? null;

        if ($modelo === null) {
            return null;
        }

        $origem = $modelo::query()->find($request->integer('origem_id'));
        $usuario = $request->user();

        return $origem !== null && ($usuario->veTodasCongregacoes() || $origem->getAttribute('congregacao_id') === $usuario->congregacao_id)
            ? $origem
            : null;
    }

    private function urlDaOrigem(Tarefa $tarefa): ?string
    {
        return match ($tarefa->origem_type) {
            (new Visitante)->getMorphClass() => route('visitantes.show', (int) $tarefa->origem_id),
            (new ChamadoManutencao)->getMorphClass() => route('manutencao.show', (int) $tarefa->origem_id),
            default => null,
        };
    }

    private function podeEditar(Request $request, Tarefa $tarefa): bool
    {
        $usuario = $request->user();

        return $tarefa->responsavel_id === $usuario->id || $tarefa->criado_por === $usuario->id || $usuario->can('tarefas.editar');
    }

    private function garantirAcesso(Request $request, Tarefa $tarefa): void
    {
        abort_unless(Tarefa::query()->visiveisPara($request->user())->whereKey($tarefa->id)->exists(), 403);
    }

    private function garantirEdicao(Request $request, Tarefa $tarefa): void
    {
        $this->garantirAcesso($request, $tarefa);
        abort_unless($this->podeEditar($request, $tarefa), 403);
    }
}
