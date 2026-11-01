<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Services\Financeiro\ExportacaoContabil;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class ExportacaoController extends Controller
{
    public function __construct(private readonly ExportacaoContabil $exportacao) {}

    public function index(Request $request): InertiaResponse
    {
        $usuario = $request->user();
        $filtros = $this->filtros($request);

        return inertia('Financeiro/Exportacao', [
            'filtros' => $filtros,
            'pendencias' => $filtros['congregacao_id'] === null
                ? []
                : $this->exportacao->pendencias($filtros['congregacao_id'], $filtros['inicio'], $filtros['fim']),
            'congregacoes' => $usuario->veTodasCongregacoes() ? Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']) : [],
        ]);
    }

    public function csv(Request $request): Response|RedirectResponse
    {
        $filtros = $this->filtros($request);
        abort_if($filtros['congregacao_id'] === null, 404);

        if ($this->exportacao->pendencias($filtros['congregacao_id'], $filtros['inicio'], $filtros['fim']) !== []) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Faltam códigos contábeis: resolva a lista antes de exportar.']);

            return back();
        }

        $formato = $request->validate([
            'separador' => ['nullable', 'in:;,|'],
            'data' => ['nullable', 'in:d/m/Y,Y-m-d'],
            'decimal' => ['nullable', 'in:",",.'],
        ]);

        activity('financeiro')->causedBy($request->user())->log('Exportou CSV contábil');

        return response($this->exportacao->csv($filtros['congregacao_id'], $filtros['inicio'], $filtros['fim'], [
            'separador' => $formato['separador'] ?? ';',
            'data' => $formato['data'] ?? 'd/m/Y',
            'decimal' => $formato['decimal'] ?? ',',
        ]), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"contabil-{$filtros['inicio']}-{$filtros['fim']}.csv\"",
        ]);
    }

    /** @return array{congregacao_id: int|null, inicio: string, fim: string} */
    private function filtros(Request $request): array
    {
        $usuario = $request->user();
        $hoje = now('America/Cuiaba');

        return [
            'congregacao_id' => $usuario->veTodasCongregacoes()
                ? ($request->integer('congregacao_id') ?: Congregacao::sede()?->id)
                : $usuario->congregacao_id,
            'inicio' => (string) $request->query('inicio', $hoje->copy()->startOfMonth()->toDateString()),
            'fim' => (string) $request->query('fim', $hoje->copy()->endOfMonth()->toDateString()),
        ];
    }
}
