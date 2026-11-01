<?php

namespace App\Http\Controllers\Patrimonio;

use App\Http\Controllers\Controller;
use App\Models\Inventario;
use App\Models\InventarioItem;
use App\Models\Setor;
use App\Rules\CongregacaoPermitida;
use App\Services\Patrimonio\InventarioDeBens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InventarioController extends Controller
{
    public function __construct(private readonly InventarioDeBens $inventarios) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();

        return inertia('Patrimonio/Inventarios', [
            'inventarios' => array_values(Inventario::query()
                ->when(! $usuario->veTodasCongregacoes(), fn ($q) => $q->where('congregacao_id', $usuario->congregacao_id))
                ->withCount('itens')
                ->orderByDesc('id')->get()
                ->map(fn (Inventario $i): array => [
                    'id' => $i->id, 'nome' => $i->nome, 'inicio' => $i->inicio->toDateString(), 'status' => $i->status,
                    'itens' => $i->itens_count, 'pendentes' => $i->itens()->where('situacao', 'pendente')->count(),
                ])->all()),
            'opcoes' => BemController::opcoes($usuario),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'nome' => ['required', 'string', 'max:255'],
        ]);

        $inventario = $this->inventarios->abrir(['congregacao_id' => (int) $dados['congregacao_id'], 'nome' => $dados['nome']], $request->user());

        return redirect()->route('patrimonio.inventarios.show', $inventario);
    }

    public function show(Request $request, Inventario $inventario): Response
    {
        $this->garantirAcesso($request, $inventario);

        return inertia('Patrimonio/Inventario', [
            'inventario' => $inventario->only(['id', 'nome', 'status']),
            'itens' => array_values($inventario->itens()->with(['bem:id,plaqueta,nome', 'setorEsperado:id,nome', 'setorEncontrado:id,nome'])->get()
                ->map(fn (InventarioItem $i): array => [
                    'id' => $i->id,
                    'plaqueta' => $i->bem?->plaqueta,
                    'nome' => $i->bem?->nome,
                    'bem_id' => $i->bem_id,
                    'situacao' => $i->situacao,
                    'situacao_rotulo' => InventarioItem::SITUACOES[$i->situacao],
                    'esperado' => $i->setorEsperado?->nome,
                    'encontrado' => $i->setorEncontrado?->nome,
                ])->all()),
        ]);
    }

    public function conferencia(Request $request, Inventario $inventario): Response
    {
        $this->garantirAcesso($request, $inventario);

        return inertia('Patrimonio/Conferencia', [
            'inventario' => $inventario->only(['id', 'nome', 'status']),
            'setores' => Setor::query()->where('congregacao_id', $inventario->congregacao_id)->where('ativo', true)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Setor $s): array => ['value' => (string) $s->id, 'label' => $s->nome])->all(),
            'faltam' => $inventario->itens()->where('situacao', 'pendente')->count(),
        ]);
    }

    public function conferir(Request $request, Inventario $inventario): JsonResponse
    {
        $this->garantirAcesso($request, $inventario);

        $dados = $request->validate([
            'codigo' => ['required', 'string', 'max:500'],
            'setor_id' => ['required', 'integer', Rule::exists('setores', 'id')->where('congregacao_id', $inventario->congregacao_id)],
            'estado' => ['required', Rule::in(['bom', 'regular', 'ruim'])],
        ]);

        $item = $this->inventarios->conferir($inventario, $dados['codigo'], (int) $dados['setor_id'], $dados['estado'], $request->user());

        return response()->json([
            'bem' => $item->bem?->nome,
            'plaqueta' => $item->bem?->plaqueta,
            'situacao' => InventarioItem::SITUACOES[$item->situacao],
            'outro_setor' => $item->situacao === 'outro_setor',
            'faltam' => $inventario->itens()->where('situacao', 'pendente')->count(),
        ]);
    }

    public function concluir(Request $request, Inventario $inventario): RedirectResponse
    {
        $this->garantirAcesso($request, $inventario);
        $this->inventarios->concluir($inventario);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inventário concluído.']);

        return back();
    }

    public function corrigirSetores(Request $request, Inventario $inventario): RedirectResponse
    {
        $this->garantirAcesso($request, $inventario);

        $dados = $request->validate(['itens' => ['required', 'array'], 'itens.*' => ['integer']]);
        $total = $this->inventarios->corrigirSetores($inventario, array_values(array_map('intval', $dados['itens'])), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$total} bem(ns) atualizado(s)."]);

        return back();
    }

    private function garantirAcesso(Request $request, Inventario $inventario): void
    {
        $usuario = $request->user();
        abort_if(! $usuario->veTodasCongregacoes() && $inventario->congregacao_id !== $usuario->congregacao_id, 404);
    }
}
