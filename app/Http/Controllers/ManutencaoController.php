<?php

namespace App\Http\Controllers;

use App\Enums\PrioridadeChamado;
use App\Enums\StatusChamado;
use App\Exports\ChamadosManutencaoExport;
use App\Http\Requests\ChamadoManutencaoRequest;
use App\Http\Requests\MoverChamadoRequest;
use App\Models\Bem;
use App\Models\ChamadoAnexo;
use App\Models\ChamadoManutencao;
use App\Models\Congregacao;
use App\Models\Setor;
use App\Models\User;
use App\Rules\CongregacaoPermitida;
use App\Services\ArquivoDoSistema;
use App\Services\MoverChamadoDeManutencao;
use App\Services\Patrimonio\MovimentarBem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ManutencaoController extends Controller
{
    public function __construct(
        private readonly ArquivoDoSistema $arquivos,
        private readonly MoverChamadoDeManutencao $movimentos,
        private readonly MovimentarBem $bens,
    ) {}

    public function index(Request $request): Response
    {
        $filtros = $this->filtros($request);

        $chamados = $this->consultaFiltrada($request, $filtros)
            ->with(['setor:id,nome', 'congregacao:id,nome', 'responsavel:id,name'])
            ->withCount('anexos')
            ->naOrdemDaFila()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (ChamadoManutencao $chamado): array => [
                'id' => $chamado->id,
                'titulo' => $chamado->titulo,
                'setor_nome' => $chamado->setor?->nome,
                'congregacao_nome' => $chamado->congregacao?->nome,
                'responsavel_nome' => $chamado->responsavel?->name,
                'prioridade' => $chamado->prioridade->value,
                'prioridade_rotulo' => $chamado->prioridade->rotulo(),
                'prioridade_tom' => $chamado->prioridade->tom(),
                'status' => $chamado->status->value,
                'status_rotulo' => $chamado->status->rotulo(),
                'status_tom' => $chamado->status->tom(),
                'data_abertura' => $chamado->data_abertura->format('Y-m-d'),
                'data_prevista' => $chamado->data_prevista?->format('Y-m-d'),
                'data_conclusao' => $chamado->data_conclusao?->format('Y-m-d'),
                'custo' => $chamado->custo,
                'anexos_count' => $chamado->anexos_count,
            ]);

        return inertia('Manutencao/Index', [
            'chamados' => $chamados,
            'filtros' => $filtros,
            'setores' => $this->setoresParaTela($request),
            'bens' => array_values(Bem::query()->visiveisPara($request->user())->emUso()->orderBy('nome')->get(['id', 'nome', 'plaqueta', 'setor_id'])
                ->map(fn (Bem $bem): array => ['value' => (string) $bem->id, 'label' => "{$bem->plaqueta} {$bem->nome}", 'setor_id' => $bem->setor_id])
                ->all()),
            'congregacoes' => $this->congregacoes(),
            'responsaveis' => $this->responsaveis(),
            'opcoes' => [
                'prioridades' => PrioridadeChamado::paraSelect(),
                'status' => StatusChamado::paraSelect(),
            ],
            'estatisticas' => $this->estatisticas($request),
            'relatorio_por_setor' => $this->relatorioPorSetor($request, $filtros),
        ]);
    }

    public function show(Request $request, ChamadoManutencao $chamado): Response
    {
        $this->garantirAcesso($request, $chamado);

        $chamado->load([
            'setor:id,nome',
            'congregacao:id,nome',
            'abertoPor:id,name',
            'responsavel:id,name',
            'anexos',
            'movimentos.registradoPor:id,name',
        ]);

        return inertia('Manutencao/Show', [
            'chamado' => [
                'id' => $chamado->id,
                'titulo' => $chamado->titulo,
                'descricao' => $chamado->descricao,
                'setor_id' => $chamado->setor_id,
                'setor_nome' => $chamado->setor?->nome,
                'congregacao_id' => $chamado->congregacao_id,
                'congregacao_nome' => $chamado->congregacao?->nome,
                'aberto_por' => $chamado->abertoPor?->name,
                'responsavel_id' => $chamado->responsavel_id,
                'responsavel_nome' => $chamado->responsavel?->name,
                'prioridade' => $chamado->prioridade->value,
                'prioridade_rotulo' => $chamado->prioridade->rotulo(),
                'prioridade_tom' => $chamado->prioridade->tom(),
                'status' => $chamado->status->value,
                'status_rotulo' => $chamado->status->rotulo(),
                'status_tom' => $chamado->status->tom(),
                'data_abertura' => $chamado->data_abertura->format('Y-m-d'),
                'data_prevista' => $chamado->data_prevista?->format('Y-m-d'),
                'data_conclusao' => $chamado->data_conclusao?->format('Y-m-d'),
                'custo' => $chamado->custo,
                'observacoes_conclusao' => $chamado->observacoes_conclusao,
                'pode_gerar_conta' => $chamado->status === StatusChamado::Concluido && (float) $chamado->custo > 0,
                // O enum decide o fluxo; a tela só oferece o que é possível.
                'proximos_status' => array_map(
                    fn (StatusChamado $s): array => [
                        'value' => $s->value,
                        'label' => $s->rotulo(),
                    ],
                    $chamado->status->proximosPossiveis(),
                ),
            ],
            'anexos' => $chamado->anexos->map(fn (ChamadoAnexo $anexo): array => [
                'id' => $anexo->id,
                'url' => $this->arquivos->url($anexo->caminho),
                'momento' => $anexo->momento,
                'nome_original' => $anexo->nome_original,
            ]),
            'movimentos' => $chamado->movimentos->map(fn ($m): array => [
                'id' => $m->id,
                'status_anterior' => $m->status_anterior?->rotulo(),
                'status_novo' => $m->status_novo->rotulo(),
                'status_tom' => $m->status_novo->tom(),
                'observacao' => $m->observacao,
                'registrado_por' => $m->registradoPor?->name,
                'quando' => $m->created_at?->setTimezone('America/Cuiaba')->format('d/m/Y H:i'),
            ]),
            'setores' => $this->setoresParaTela($request),
            'congregacoes' => $this->congregacoes(),
            'responsaveis' => $this->responsaveis(),
            'opcoes' => ['prioridades' => PrioridadeChamado::paraSelect()],
        ]);
    }

    public function store(ChamadoManutencaoRequest $request): RedirectResponse
    {
        $dados = $request->safe()->except(['fotos', 'bem_em_manutencao']);

        $chamado = DB::transaction(function () use ($request, $dados): ChamadoManutencao {
            $chamado = new ChamadoManutencao($dados);
            $chamado->status = StatusChamado::Aberto;
            $chamado->aberto_por = $request->user()->getKey();
            $chamado->save();

            $this->guardarFotos($request, $chamado, 'antes');
            $this->movimentos->registrarAbertura($chamado, $request->user());

            // So com a marca: chamado de ar barulhento nao tira o aparelho de uso.
            if ($chamado->bem !== null && $request->boolean('bem_em_manutencao')) {
                $this->bens->enviarParaManutencao($chamado->bem, $request->user(), "Chamado {$chamado->titulo}");
            }

            return $chamado;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Chamado aberto.']);

        return redirect()->route('manutencao.show', $chamado);
    }

    public function update(ChamadoManutencaoRequest $request, ChamadoManutencao $chamado): RedirectResponse
    {
        $this->garantirAcesso($request, $chamado);

        DB::transaction(function () use ($request, $chamado): void {
            $chamado->update($request->safe()->except(['fotos', 'bem_em_manutencao']));
            $this->guardarFotos($request, $chamado, 'antes');
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Chamado atualizado.']);

        return back();
    }

    public function mover(MoverChamadoRequest $request, ChamadoManutencao $chamado): RedirectResponse
    {
        $this->garantirAcesso($request, $chamado);

        $dados = $request->validated();

        try {
            $this->movimentos->mover(
                $chamado,
                StatusChamado::from($dados['status']),
                isset($dados['data_conclusao']) ? Carbon::parse($dados['data_conclusao']) : null,
                $dados['observacao'] ?? null,
                isset($dados['custo']) ? (string) $dados['custo'] : null,
                $request->user(),
            );
        } catch (RuntimeException $erro) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $erro->getMessage()]);

            return back();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Status atualizado e registrado na linha do tempo.',
        ]);

        return back();
    }

    /** Fotos do "depois" — enviadas junto com a conclusão ou depois dela. */
    public function anexarFotos(Request $request, ChamadoManutencao $chamado): RedirectResponse
    {
        abort_unless($request->user()->can('manutencao.editar'), 403);
        $this->garantirAcesso($request, $chamado);

        $request->validate([
            'fotos' => ['required', 'array', 'max:6'],
            'fotos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'momento' => ['required', 'in:antes,depois'],
        ]);

        $this->guardarFotos($request, $chamado, (string) $request->input('momento'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fotos anexadas.']);

        return back();
    }

    public function removerAnexo(Request $request, ChamadoManutencao $chamado, ChamadoAnexo $anexo): RedirectResponse
    {
        abort_unless($request->user()->can('manutencao.editar'), 403);
        $this->garantirAcesso($request, $chamado);
        abort_if($anexo->chamado_manutencao_id !== $chamado->id, 404);

        $this->arquivos->apagar($anexo->caminho);
        $anexo->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Anexo removido.']);

        return back();
    }

    public function destroy(Request $request, ChamadoManutencao $chamado): RedirectResponse
    {
        abort_unless($request->user()->can('manutencao.deletar'), 403);
        $this->garantirAcesso($request, $chamado);

        $chamado->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Chamado removido.']);

        return redirect()->route('manutencao.index');
    }

    public function exportar(Request $request): BinaryFileResponse
    {
        abort_unless($request->user()->can('manutencao.visualizar'), 403);

        $consulta = $this->consultaFiltrada($request, $this->filtros($request))
            ->with(['setor:id,nome', 'responsavel:id,name']);

        return Excel::download(new ChamadosManutencaoExport($consulta), 'chamados-manutencao.xlsx');
    }

    // -------------------------------------------------------------- Setores

    public function guardarSetor(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('manutencao.cadastrar'), 403);

        $dados = $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'nome' => ['required', 'string', 'max:255'],
        ], [], ['congregacao_id' => 'congregação']);

        Setor::create([...$dados, 'ativo' => true]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Setor criado.']);

        return back();
    }

    public function atualizarSetor(Request $request, Setor $setor): RedirectResponse
    {
        abort_unless($request->user()->can('manutencao.editar'), 403);
        $this->garantirAcessoAoSetor($request, $setor);

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'ativo' => ['boolean'],
        ]);

        $setor->update($dados);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Setor atualizado.']);

        return back();
    }

    /** Setor com chamados é inativado, não excluído — o histórico fica. */
    public function removerSetor(Request $request, Setor $setor): RedirectResponse
    {
        abort_unless($request->user()->can('manutencao.deletar'), 403);
        $this->garantirAcessoAoSetor($request, $setor);

        if ($setor->temBens()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'O setor tem bens do patrimônio. Transfira os bens antes.']);

            return back();
        }

        if ($setor->chamados()->exists()) {
            $setor->update(['ativo' => false]);

            Inertia::flash('toast', [
                'type' => 'info',
                'message' => 'O setor tem chamados registrados e foi inativado em vez de excluído.',
            ]);

            return back();
        }

        $setor->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Setor removido.']);

        return back();
    }

    // ------------------------------------------------------------- Internos

    /**
     * @return array<string, string>
     */
    private function filtros(Request $request): array
    {
        return [
            'busca' => trim((string) $request->query('busca', '')),
            'congregacao_id' => (string) $request->query('congregacao_id', ''),
            'setor_id' => (string) $request->query('setor_id', ''),
            'status' => (string) $request->query('status', ''),
            'prioridade' => (string) $request->query('prioridade', ''),
            'de' => (string) $request->query('de', ''),
            'ate' => (string) $request->query('ate', ''),
        ];
    }

    /**
     * @param  array<string, string>  $filtros
     * @return Builder<ChamadoManutencao>
     */
    private function consultaFiltrada(Request $request, array $filtros): Builder
    {
        return ChamadoManutencao::query()
            ->visiveisPara(
                $request->user(),
                $filtros['congregacao_id'] === '' ? null : (int) $filtros['congregacao_id'],
            )
            ->when($filtros['busca'] !== '', function (Builder $query) use ($filtros): void {
                $termo = '%'.$filtros['busca'].'%';
                $query->where(function (Builder $q) use ($termo): void {
                    $q->where('titulo', 'like', $termo)->orWhere('descricao', 'like', $termo);
                });
            })
            ->when($filtros['setor_id'] !== '', fn (Builder $q) => $q->where('setor_id', $filtros['setor_id']))
            ->when($filtros['status'] !== '', fn (Builder $q) => $q->where('status', $filtros['status']))
            ->when($filtros['prioridade'] !== '', fn (Builder $q) => $q->where('prioridade', $filtros['prioridade']))
            ->when($filtros['de'] !== '', fn (Builder $q) => $q->whereDate('data_abertura', '>=', $filtros['de']))
            ->when($filtros['ate'] !== '', fn (Builder $q) => $q->whereDate('data_abertura', '<=', $filtros['ate']));
    }

    /**
     * @return array<string, mixed>
     */
    private function estatisticas(Request $request): array
    {
        $base = fn (): Builder => ChamadoManutencao::query()->visiveisPara($request->user());

        return [
            'abertos' => (clone $base())->where('status', StatusChamado::Aberto)->count(),
            'em_andamento' => (clone $base())->where('status', StatusChamado::EmAndamento)->count(),
            'concluidos_no_mes' => (clone $base())
                ->where('status', StatusChamado::Concluido)
                ->whereYear('data_conclusao', now()->year)
                ->whereMonth('data_conclusao', now()->month)
                ->count(),
            'urgentes' => (clone $base())
                ->emAberto()
                ->where('prioridade', PrioridadeChamado::Urgente)
                ->count(),
        ];
    }

    /**
     * Chamados e custo por setor, dentro do filtro atual — o relatório simples
     * pedido pela liderança.
     *
     * @param  array<string, string>  $filtros
     * @return array<int, array<string, mixed>>
     */
    private function relatorioPorSetor(Request $request, array $filtros): array
    {
        $linhas = $this->consultaFiltrada($request, $filtros)
            ->selectRaw('setor_id, COUNT(*) as total, SUM(custo) as custo_total')
            ->groupBy('setor_id')
            ->pluck('custo_total', 'setor_id');

        $totais = $this->consultaFiltrada($request, $filtros)
            ->selectRaw('setor_id, COUNT(*) as total')
            ->groupBy('setor_id')
            ->pluck('total', 'setor_id');

        $nomes = Setor::query()->whereIn('id', $totais->keys())->pluck('nome', 'id');

        $relatorio = [];

        foreach ($totais as $setorId => $total) {
            $relatorio[] = [
                'setor_id' => $setorId,
                'setor_nome' => $nomes[$setorId] ?? '—',
                'total' => $total,
                'custo_total' => (float) ($linhas[$setorId] ?? 0),
            ];
        }

        usort($relatorio, fn (array $a, array $b): int => $b['total'] <=> $a['total']);

        return $relatorio;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function setoresParaTela(Request $request): array
    {
        $setores = [];

        foreach (Setor::query()->visiveisPara($request->user())->orderBy('nome')->withCount('chamados')->get() as $setor) {
            $setores[] = [
                'id' => $setor->id,
                'nome' => $setor->nome,
                'ativo' => $setor->ativo,
                'congregacao_id' => $setor->congregacao_id,
                'chamados_count' => $setor->chamados_count,
            ];
        }

        return $setores;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function responsaveis(): array
    {
        $usuarios = [];

        foreach (User::query()->where('ativo', true)->orderBy('name')->get(['id', 'name']) as $usuario) {
            $usuarios[] = ['value' => (string) $usuario->id, 'label' => $usuario->name];
        }

        return $usuarios;
    }

    /**
     * @return Collection<int, mixed>
     */
    private function congregacoes(): Collection
    {
        return Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']);
    }

    private function guardarFotos(Request $request, ChamadoManutencao $chamado, string $momento): void
    {
        foreach ($request->file('fotos', []) as $foto) {
            $caminho = $this->arquivos->guardar($foto, 'manutencao');

            if ($caminho === null) {
                continue;
            }

            $chamado->anexos()->create([
                'caminho' => $caminho,
                'nome_original' => $foto->getClientOriginalName(),
                'momento' => $momento,
                'enviado_por' => $request->user()->getKey(),
            ]);
        }
    }

    private function garantirAcesso(Request $request, ChamadoManutencao $chamado): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $chamado->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }

    private function garantirAcessoAoSetor(Request $request, Setor $setor): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $setor->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }
}
