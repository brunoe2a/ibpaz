<?php

namespace App\Http\Controllers\Patrimonio;

use App\Http\Controllers\Controller;
use App\Models\Bem;
use App\Models\BemDocumento;
use App\Models\BemFoto;
use App\Models\BemMovimento;
use App\Models\ChamadoManutencao;
use App\Models\Congregacao;
use App\Models\ContaFinanceira;
use App\Models\Departamento;
use App\Models\Fornecedor;
use App\Models\Membro;
use App\Models\PatrimonioCategoria;
use App\Models\Setor;
use App\Models\User;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\ArquivoDoSistema;
use App\Services\Patrimonio\CadastroDeBens;
use App\Services\Patrimonio\MovimentarBem;
use App\Support\QrCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BemController extends Controller
{
    public function __construct(
        private readonly CadastroDeBens $cadastro,
        private readonly MovimentarBem $movimentos,
        private readonly ArquivoDoSistema $arquivos,
    ) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $veValor = self::veValor($usuario);
        $filtros = [
            'busca' => (string) $request->query('busca', ''),
            'setor_id' => (string) $request->query('setor_id', ''),
            'categoria_id' => (string) $request->query('categoria_id', ''),
            'status' => (string) $request->query('status', ''),
            'congregacao_id' => (string) $request->query('congregacao_id', ''),
        ];

        $base = fn (): Builder => Bem::query()->visiveisPara($usuario)
            ->when($filtros['congregacao_id'] !== '', fn (Builder $q) => $q->where('congregacao_id', $filtros['congregacao_id']));
        $hoje = now('America/Cuiaba');

        return inertia('Patrimonio/Index', [
            'bens' => $base()
                // Baixado fica no historico: so aparece quando pedem por ele.
                ->when($filtros['status'] === '', fn (Builder $q) => $q->emUso(), fn (Builder $q) => $q->where('status', $filtros['status']))
                ->when($filtros['setor_id'] !== '', fn (Builder $q) => $q->where('setor_id', $filtros['setor_id']))
                ->when($filtros['categoria_id'] !== '', fn (Builder $q) => $q->where('categoria_id', $filtros['categoria_id']))
                ->when($filtros['busca'] !== '', fn (Builder $q) => $q->where(fn (Builder $b) => $b
                    ->where('nome', 'like', "%{$filtros['busca']}%")->orWhere('plaqueta', 'like', "%{$filtros['busca']}%")))
                ->with(['setor:id,nome', 'categoria:id,nome'])
                ->orderByDesc('id')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (Bem $bem): array => [
                    'id' => $bem->id,
                    'plaqueta' => $bem->plaqueta,
                    'nome' => $bem->nome,
                    'setor' => $bem->setor?->nome,
                    'categoria' => $bem->categoria?->nome,
                    'status' => $bem->status,
                    'status_rotulo' => Bem::STATUS[$bem->status],
                    'valor' => $veValor ? $bem->valor_aquisicao : null,
                ]),
            'filtros' => $filtros,
            'indicadores' => [
                'ativos' => $base()->emUso()->count(),
                'valor_total' => $veValor ? number_format((float) $base()->emUso()->sum('valor_aquisicao'), 2, '.', '') : null,
                'aguardando' => $usuario->can('patrimonio.editar') ? $this->cadastro->aguardando($usuario)->count() : null,
                'garantias' => $base()->emUso()->whereBetween('garantia_ate', [$hoje->toDateString(), $hoje->copy()->addDays(30)->toDateString()])->count(),
            ],
            'pendencias' => array_values($base()->where('status', 'emprestado')->whereDate('previsao_devolucao', '<', $hoje->toDateString())
                ->get(['id', 'plaqueta', 'nome', 'previsao_devolucao'])
                ->map(fn (Bem $bem): array => ['id' => $bem->id, 'plaqueta' => $bem->plaqueta, 'nome' => $bem->nome, 'previsao' => $bem->previsao_devolucao?->toDateString()])
                ->all()),
            'ver_valor' => $veValor,
            'opcoes' => $this->opcoes($usuario),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $bem = $this->cadastro->cadastrar($this->validar($request));

        return redirect()->route('patrimonio.show', $bem);
    }

    public function show(Request $request, Bem $bem): Response
    {
        $this->garantirAcesso($request, $bem);
        $usuario = $request->user();
        $veValor = self::veValor($usuario);
        $bem->load(['categoria', 'setor:id,nome', 'congregacao:id,nome', 'departamento:id,nome', 'responsavel:id,nome', 'fornecedor:id,nome', 'fotos', 'documentos']);

        $chamados = ChamadoManutencao::query()->where('bem_id', $bem->id)->orderByDesc('data_abertura')->get(['id', 'titulo', 'status', 'data_abertura', 'custo']);

        return inertia('Patrimonio/Show', [
            'bem' => [
                ...$bem->only(['id', 'plaqueta', 'nome', 'descricao', 'marca', 'modelo', 'numero_serie', 'status', 'forma_aquisicao', 'doador', 'documento',
                    'congregacao_id', 'categoria_id', 'setor_id', 'departamento_id', 'responsavel_membro_id', 'motivo_baixa', 'lancamento_baixa_id']),
                'status_rotulo' => Bem::STATUS[$bem->status],
                'categoria' => $bem->categoria?->nome,
                'setor' => $bem->setor?->nome,
                'congregacao' => $bem->congregacao?->nome,
                'departamento' => $bem->departamento?->nome,
                'responsavel' => $bem->responsavel?->nome,
                'fornecedor' => $veValor ? $bem->fornecedor?->nome : null,
                'fornecedor_id' => $veValor ? $bem->fornecedor_id : null,
                'data_aquisicao' => $bem->data_aquisicao?->toDateString(),
                'garantia_ate' => $bem->garantia_ate?->toDateString(),
                'previsao_devolucao' => $bem->previsao_devolucao?->toDateString(),
                'baixado_em' => $bem->baixado_em?->toDateString(),
                'baixa_pendente' => $bem->status !== 'baixado' && $bem->baixa_solicitada_por !== null,
                'baixa_pedida_por_mim' => $bem->baixa_solicitada_por === $usuario->id,
                'valor_aquisicao' => $veValor ? $bem->valor_aquisicao : null,
                'valor_atual' => $veValor ? $bem->valorDepreciado() : null,
                'valor_baixa' => $veValor ? $bem->valor_baixa : null,
                'custo_manutencao' => $veValor ? number_format((float) $chamados->sum('custo'), 2, '.', '') : null,
            ],
            'fotos' => array_values($bem->fotos->map(fn (BemFoto $f): array => ['id' => $f->id, 'url' => $this->arquivos->url($f->caminho)])->all()),
            'documentos' => array_values($bem->documentos->map(fn (BemDocumento $d): array => ['id' => $d->id, 'nome' => $d->nome_original])->all()),
            'movimentos' => array_values(BemMovimento::query()->where('bem_id', $bem->id)->with(['autor:id,name', 'membroDestino:id,nome', 'setorDestino:id,nome'])->orderByDesc('id')->get()
                ->map(fn (BemMovimento $m): array => [
                    'id' => $m->id,
                    'tipo' => BemMovimento::TIPOS[$m->tipo],
                    'data' => $m->data->toDateString(),
                    'destino' => $m->setorDestino->nome ?? $m->membroDestino->nome ?? $m->destino_pessoa,
                    'observacao' => $m->observacao,
                    'autor' => $m->autor?->name,
                ])->all()),
            'chamados' => array_values($chamados->map(fn (ChamadoManutencao $c): array => [
                'id' => $c->id, 'titulo' => $c->titulo, 'status' => $c->status->rotulo(), 'data' => $c->data_abertura->toDateString(), 'custo' => $veValor ? $c->custo : null,
            ])->all()),
            'ver_valor' => $veValor,
            'opcoes' => $usuario->can('patrimonio.editar') ? $this->opcoes($usuario) : null,
            'contas' => $usuario->can('financeiro.cadastrar') ? ContaFinanceira::query()->where('congregacao_id', $bem->congregacao_id)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (ContaFinanceira $c): array => ['value' => (string) $c->id, 'label' => $c->nome])->all() : [],
        ]);
    }

    public function update(Request $request, Bem $bem): RedirectResponse
    {
        $this->garantirAcesso($request, $bem);

        // Mudar de setor ou congregacao e movimento: passa por `transferir`, com historico.
        $dados = array_diff_key($this->validar($request, $bem), array_flip(['congregacao_id', 'setor_id']));
        $bem->update($dados);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bem atualizado.']);

        return back();
    }

    public function destroy(Request $request, Bem $bem): RedirectResponse
    {
        $this->garantirAcesso($request, $bem);
        $bem->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bem removido. A plaqueta não volta a ser usada.']);

        return redirect()->route('patrimonio.index');
    }

    /** O QR leva so a plaqueta: quem le sem login para na tela de entrar. */
    public function porPlaqueta(Request $request, string $plaqueta): RedirectResponse
    {
        $bem = Bem::query()->visiveisPara($request->user())->where('plaqueta', $plaqueta)->firstOrFail();

        return redirect()->route('patrimonio.show', $bem);
    }

    public function transferir(Request $request, Bem $bem): RedirectResponse
    {
        $this->garantirAcesso($request, $bem);
        $usuario = $request->user();

        $dados = $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($usuario)],
            'setor_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('setores', $request->integer('congregacao_id'), 'O setor é de outra congregação.')],
            'observacao' => ['nullable', 'string', 'max:500'],
        ]);

        $this->movimentos->transferir($bem, [
            'congregacao_id' => (int) $dados['congregacao_id'],
            'setor_id' => isset($dados['setor_id']) ? (int) $dados['setor_id'] : null,
            'observacao' => $dados['observacao'] ?? null,
        ], $usuario);

        return $this->feito('Transferência registrada.');
    }

    public function emprestar(Request $request, Bem $bem): RedirectResponse
    {
        $this->garantirAcesso($request, $bem);

        $dados = $request->validate([
            'membro_id' => ['nullable', 'integer', 'required_without:pessoa'],
            'pessoa' => ['nullable', 'string', 'max:255', 'required_without:membro_id'],
            'previsao_devolucao' => ['required', 'date', 'after_or_equal:today'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ]);

        abort_unless(empty($dados['membro_id']) || Membro::query()->visiveisPara($request->user())->whereKey($dados['membro_id'])->exists(), 404);

        $this->movimentos->emprestar($bem, $dados, $request->user());

        return $this->feito('Empréstimo registrado.');
    }

    public function devolver(Request $request, Bem $bem): RedirectResponse
    {
        $this->garantirAcesso($request, $bem);
        $this->movimentos->devolver($bem, $request->user());

        return $this->feito('Devolução registrada.');
    }

    public function manutencao(Request $request, Bem $bem): RedirectResponse
    {
        $this->garantirAcesso($request, $bem);

        $bem->status === 'em_manutencao'
            ? $this->movimentos->retornar($bem, $request->user())
            : $this->movimentos->enviarParaManutencao($bem, $request->user());

        return $this->feito('Situação do bem atualizada.');
    }

    public function baixar(Request $request, Bem $bem): RedirectResponse
    {
        $this->garantirAcesso($request, $bem);

        $dados = $request->validate([
            'motivo' => ['required', Rule::in(array_keys(Bem::MOTIVOS_BAIXA))],
            'valor' => ['nullable', 'numeric', 'min:0', 'required_if:motivo,venda'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->feito($this->movimentos->baixar($bem, $dados, $request->user())
            ? 'Bem baixado.'
            : 'O valor passa da alçada: outra pessoa precisa aprovar a baixa.');
    }

    public function lancarVenda(Request $request, Bem $bem): RedirectResponse
    {
        $this->garantirAcesso($request, $bem);

        $dados = $request->validate(['conta_id' => ['required', 'integer', new PertenceAMesmaCongregacao('contas_financeiras', $bem->congregacao_id, 'A conta é de outra congregação.')]]);
        $this->movimentos->lancarVenda($bem, (int) $dados['conta_id'], $request->user());

        return $this->feito('Entrada lançada na tesouraria.');
    }

    public function anexar(Request $request, Bem $bem): RedirectResponse
    {
        $this->garantirAcesso($request, $bem);

        $request->validate([
            'tipo' => ['required', Rule::in(['foto', 'documento'])],
            'arquivo' => $request->input('tipo') === 'foto'
                ? ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096']
                : ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $arquivo = $request->file('arquivo');
        $caminho = $this->arquivos->guardar($arquivo, "patrimonio/{$bem->id}");
        abort_if($caminho === null, 500);

        $modelo = $request->input('tipo') === 'foto' ? BemFoto::class : BemDocumento::class;
        $modelo::create(['bem_id' => $bem->id, 'caminho' => $caminho, 'nome_original' => $arquivo->getClientOriginalName(), 'enviado_por' => $request->user()->id]);

        return $this->feito('Arquivo anexado.');
    }

    public function baixarDocumento(Request $request, Bem $bem, BemDocumento $documento): StreamedResponse
    {
        $this->garantirAcesso($request, $bem);
        abort_if($documento->bem_id !== $bem->id, 404);

        return Storage::disk((string) config('filesystems.default'))->download($documento->caminho, $documento->nome_original);
    }

    public function etiquetas(Request $request): HttpResponse
    {
        $dados = $request->validate(['setor_id' => ['nullable', 'integer'], 'ids' => ['nullable', 'array'], 'ids.*' => ['integer']]);

        $bens = Bem::query()->visiveisPara($request->user())->emUso()
            ->when(! empty($dados['setor_id']), fn (Builder $q) => $q->where('setor_id', $dados['setor_id']))
            ->when(! empty($dados['ids']), fn (Builder $q) => $q->whereIn('id', $dados['ids']))
            ->orderBy('plaqueta')
            ->get(['id', 'plaqueta', 'nome'])
            ->map(fn (Bem $bem): array => [
                'plaqueta' => $bem->plaqueta,
                'qr' => 'data:image/png;base64,'.base64_encode(QrCode::png(route('patrimonio.plaqueta', $bem->plaqueta), 220)),
            ]);

        abort_if($bens->isEmpty(), 404);

        return Pdf::loadView('pdf.etiquetas-patrimonio', ['etiquetas' => $bens->chunk(3)])->setPaper('a4')->stream('etiquetas.pdf');
    }

    public static function veValor(User $usuario): bool
    {
        return $usuario->can('patrimonio.editar') || $usuario->can('financeiro.visualizar');
    }

    /** @return array<string, mixed> */
    public static function opcoes(User $usuario): array
    {
        return [
            'categorias' => PatrimonioCategoria::query()->where('ativa', true)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (PatrimonioCategoria $c): array => ['value' => (string) $c->id, 'label' => $c->nome])->all(),
            'setores' => Setor::query()->visiveisPara($usuario)->where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'congregacao_id'])
                ->map(fn (Setor $s): array => ['value' => (string) $s->id, 'label' => $s->nome, 'congregacao_id' => $s->congregacao_id])->all(),
            'departamentos' => Departamento::query()->visiveisPara($usuario)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Departamento $d): array => ['value' => (string) $d->id, 'label' => $d->nome])->all(),
            'membros' => Membro::query()->visiveisPara($usuario)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Membro $m): array => ['value' => (string) $m->id, 'label' => $m->nome])->all(),
            'fornecedores' => Fornecedor::query()->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Fornecedor $f): array => ['value' => (string) $f->id, 'label' => $f->nome])->all(),
            'congregacoes' => Congregacao::query()->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->whereKey($usuario->congregacao_id))->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Congregacao $c): array => ['value' => (string) $c->id, 'label' => $c->nome])->all(),
            'status' => collect(Bem::STATUS)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
            'formas' => collect(Bem::FORMAS)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
            'motivos' => collect(Bem::MOTIVOS_BAIXA)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
            'congregacao_padrao' => $usuario->congregacao_id ?? Congregacao::sede()?->id,
        ];
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, ?Bem $bem = null): array
    {
        $congregacao = $bem === null ? $request->integer('congregacao_id') : $bem->congregacao_id;

        return $request->validate([
            'congregacao_id' => [Rule::requiredIf($bem === null), 'integer', new CongregacaoPermitida($request->user())],
            'categoria_id' => ['required', 'integer', 'exists:patrimonio_categorias,id'],
            'nome' => ['required', 'string', 'max:255'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'marca' => ['nullable', 'string', 'max:255'],
            'modelo' => ['nullable', 'string', 'max:255'],
            'numero_serie' => ['nullable', 'string', 'max:255'],
            'setor_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('setores', $congregacao, 'O setor é de outra congregação.')],
            'departamento_id' => ['nullable', 'integer', 'exists:departamentos,id'],
            'responsavel_membro_id' => ['nullable', 'integer', 'exists:membros,id'],
            'data_aquisicao' => ['nullable', 'date'],
            'valor_aquisicao' => ['nullable', 'numeric', 'min:0'],
            'forma_aquisicao' => ['required', Rule::in(array_keys(Bem::FORMAS))],
            'fornecedor_id' => ['nullable', 'integer', 'exists:fornecedores,id'],
            'doador' => ['nullable', 'string', 'max:255', 'required_if:forma_aquisicao,doacao'],
            'documento' => ['nullable', 'string', 'max:255'],
            'garantia_ate' => ['nullable', 'date'],
        ]) + ['valor_aquisicao' => 0];
    }

    private function feito(string $mensagem): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensagem]);

        return back();
    }

    private function garantirAcesso(Request $request, Bem $bem): void
    {
        abort_unless(Bem::query()->visiveisPara($request->user())->whereKey($bem->id)->exists(), 404);
    }
}
