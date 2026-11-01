<?php

namespace App\Http\Controllers\Infantil;

use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\InfantilSala;
use App\Models\Setor;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SalaController extends Controller
{
    public function index(Request $request): Response
    {
        $usuario = $request->user();

        return inertia('Infantil/Salas', [
            'salas' => InfantilSala::query()->visiveisPara($usuario)->orderBy('idade_minima')->get()->all(),
            'setores' => Setor::query()->visiveisPara($usuario)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Setor $s): array => ['value' => (string) $s->id, 'label' => $s->nome])->all(),
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'congregacao_padrao' => $usuario->congregacao_id ?? Congregacao::sede()?->id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        InfantilSala::create($this->validar($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sala criada.']);

        return back();
    }

    public function update(Request $request, InfantilSala $sala): RedirectResponse
    {
        abort_unless(InfantilSala::query()->visiveisPara($request->user())->whereKey($sala->id)->exists(), 403);

        $sala->update($this->validar($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sala atualizada.']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validar(Request $request): array
    {
        return $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'nome' => ['required', 'string', 'max:255'],
            'idade_minima' => ['required', 'integer', 'between:0,17'],
            'idade_maxima' => ['required', 'integer', 'between:0,17', 'gte:idade_minima'],
            'capacidade' => ['nullable', 'integer', 'min:1'],
            'setor_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('setores', $request->integer('congregacao_id'))],
            'ativa' => ['required', 'boolean'],
        ]);
    }
}
