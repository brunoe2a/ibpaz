<?php

namespace App\Http\Controllers\Financeiro;

use App\Enums\FormaFinanceira;
use App\Enums\StatusMembro;
use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\ContaFinanceira;
use App\Models\ContagemCulto;
use App\Models\ContagemItem;
use App\Models\ContribuicaoTipo;
use App\Models\Membro;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\Financeiro\ContagemDoCulto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ContagemController extends Controller
{
    public function __construct(private readonly ContagemDoCulto $contagens) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();

        return inertia('Financeiro/Contagens', [
            'contagens' => ContagemCulto::query()->visiveisPara($usuario)
                ->with(['conta:id,nome', 'primeiroContador:id,name', 'segundoContador:id,name'])
                ->withSum('itens as total', 'valor')
                ->orderByDesc('data')
                ->orderByDesc('id')
                ->limit(60)
                ->get()
                ->map(fn (ContagemCulto $contagem): array => [
                    'id' => $contagem->id,
                    'data' => $contagem->data->toDateString(),
                    'conta_nome' => $contagem->conta?->nome,
                    'status' => $contagem->status,
                    'status_rotulo' => ContagemCulto::ROTULOS_STATUS[$contagem->status],
                    'total' => (float) $contagem->getAttribute('total'),
                    'contadores' => implode(' e ', array_filter([$contagem->primeiroContador?->name, $contagem->segundoContador?->name])),
                ])->all(),
            'contas' => ContaFinanceira::query()->visiveisPara($usuario)->where('ativa', true)->orderBy('nome')->get(['id', 'nome', 'congregacao_id'])
                ->map(fn (ContaFinanceira $conta): array => ['value' => (string) $conta->id, 'label' => $conta->nome, 'congregacao_id' => $conta->congregacao_id])->all(),
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'congregacao_padrao' => $usuario->congregacao_id ?? Congregacao::sede()?->id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $congregacao = $request->integer('congregacao_id');

        $dados = $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'conta_id' => ['required', 'integer', new PertenceAMesmaCongregacao('contas_financeiras', $congregacao)],
            'data_culto' => ['required', 'date'],
            'observacoes' => ['nullable', 'string', 'max:1000'],
        ]);

        $contagem = ContagemCulto::create([...$dados, 'data' => $dados['data_culto'], 'contado_por_1' => $request->user()->id]);

        return redirect()->route('financeiro.contagens.show', $contagem);
    }

    public function show(Request $request, ContagemCulto $contagem): Response
    {
        $this->garantirAcesso($request, $contagem);
        $usuario = $request->user();
        $vePessoa = $usuario->can('contribuicoes.visualizar');

        $contagem->load(['conta:id,nome', 'primeiroContador:id,name', 'segundoContador:id,name', 'itens.membro:id,nome']);

        return inertia('Financeiro/Contagem', [
            'contagem' => [
                'id' => $contagem->id,
                'data' => $contagem->data->toDateString(),
                'status' => $contagem->status,
                'status_rotulo' => ContagemCulto::ROTULOS_STATUS[$contagem->status],
                'conta_nome' => $contagem->conta?->nome,
                'contado_por_1' => $contagem->contado_por_1,
                'primeiro_nome' => $contagem->primeiroContador?->name,
                'segundo_nome' => $contagem->segundoContador?->name,
                'observacoes' => $contagem->observacoes,
            ],
            // Sem a permissao, a grade vem somada: envelope com nome seria valor por pessoa.
            'itens' => $vePessoa
                ? $contagem->itens->map(fn (ContagemItem $item): array => [
                    'tipo_id' => $item->tipo_id,
                    'forma' => $item->forma,
                    'valor' => (float) $item->valor,
                    'membro_id' => $item->membro_id,
                    'membro_nome' => $item->membro?->nome,
                ])->all()
                : $contagem->itens
                    ->groupBy(fn (ContagemItem $item): string => "{$item->tipo_id}|{$item->forma}")
                    ->map(fn ($grupo): array => [
                        'tipo_id' => $grupo->first()->tipo_id,
                        'forma' => $grupo->first()->forma,
                        'valor' => $grupo->sum(fn (ContagemItem $item): int => (int) round((float) $item->valor * 100)) / 100,
                        'membro_id' => null,
                        'membro_nome' => null,
                    ])->values()->all(),
            'tipos' => ContribuicaoTipo::query()->where('ativo', true)->orderBy('id')->get(['id', 'nome']),
            'formas' => array_values(array_filter(FormaFinanceira::paraSelect(), fn (array $f): bool => $f['value'] !== 'online')),
            'membros' => $vePessoa
                ? Membro::query()->where('congregacao_id', $contagem->congregacao_id)->where('status', StatusMembro::Ativo)->orderBy('nome')->get(['id', 'nome'])
                    ->map(fn (Membro $m): array => ['value' => (string) $m->id, 'label' => $m->nome])->all()
                : [],
            'pode_escrever' => $usuario->can('contribuicoes.cadastrar'),
            'usuario_id' => $usuario->id,
        ]);
    }

    /** Grava a grade inteira. Depois de conferida, a contagem nao muda mais. */
    public function guardarItens(Request $request, ContagemCulto $contagem): RedirectResponse
    {
        $this->garantirAcesso($request, $contagem);

        if ($contagem->status !== ContagemCulto::ABERTA) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Esta contagem já foi conferida.']);

            return back();
        }

        $dados = $request->validate([
            'itens' => ['present', 'array', 'max:500'],
            'itens.*.tipo_id' => ['required', 'integer', 'exists:contribuicao_tipos,id'],
            'itens.*.forma' => ['required', Rule::enum(FormaFinanceira::class)],
            'itens.*.valor' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'itens.*.membro_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('membros', $contagem->congregacao_id)],
        ]);

        DB::transaction(function () use ($contagem, $dados): void {
            $contagem->itens()->delete();
            $contagem->itens()->createMany($dados['itens']);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contagem salva.']);

        return back();
    }

    public function conferir(Request $request, ContagemCulto $contagem): RedirectResponse
    {
        $this->garantirAcesso($request, $contagem);

        $this->contagens->conferir($contagem, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contagem conferida.']);

        return back();
    }

    public function lancar(Request $request, ContagemCulto $contagem): RedirectResponse
    {
        $this->garantirAcesso($request, $contagem);

        $this->contagens->lancar($contagem, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contagem lançada no financeiro.']);

        return back();
    }

    private function garantirAcesso(Request $request, ContagemCulto $contagem): void
    {
        abort_unless(ContagemCulto::query()->visiveisPara($request->user())->whereKey($contagem->id)->exists(), 403);
    }
}
