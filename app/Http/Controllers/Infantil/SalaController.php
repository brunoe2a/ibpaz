<?php

namespace App\Http\Controllers\Infantil;

use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\InfantilCheckin;
use App\Models\InfantilSala;
use App\Models\InfantilSessao;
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

    public function show(Request $request, InfantilSala $sala): Response
    {
        abort_unless(InfantilSala::query()->visiveisPara($request->user())->whereKey($sala->id)->exists(), 403);

        $hoje = now('America/Cuiaba');
        $sala->load(['congregacao:id,nome', 'setor:id,nome']);

        // Campos escolhidos a dedo: o hash do codigo de retirada nao sai daqui.
        $presentes = InfantilCheckin::query()
            ->where('sala_id', $sala->id)
            ->whereNull('checkout_em')
            ->whereHas('sessao', fn ($q) => $q->whereDate('data', $hoje->toDateString()))
            ->with('crianca:id,nome,data_nascimento')
            ->orderBy('checkin_em')
            ->get()
            ->map(fn (InfantilCheckin $checkin): array => [
                'id' => $checkin->id,
                'crianca_id' => $checkin->crianca_id,
                'nome' => $checkin->crianca->nome,
                'idade' => $checkin->crianca->idadeEm($hoje->toDateString()),
                'entrada' => $checkin->checkin_em->setTimezone('America/Cuiaba')->format('H:i'),
            ])->all();

        $sessoes = InfantilSessao::query()
            ->whereHas('checkins', fn ($q) => $q->where('sala_id', $sala->id))
            ->withCount(['checkins as total' => fn ($q) => $q->where('sala_id', $sala->id)])
            ->orderByDesc('data')
            ->limit(10)
            ->get()
            ->map(fn (InfantilSessao $sessao): array => [
                'id' => $sessao->id,
                'data' => $sessao->data->toDateString(),
                'total' => (int) $sessao->getAttribute('total'),
            ])->all();

        return inertia('Infantil/Sala', [
            'sala' => [
                ...$sala->only(['id', 'nome', 'idade_minima', 'idade_maxima', 'capacidade', 'ativa']),
                'setor_nome' => $sala->setor?->nome,
                'congregacao_nome' => $sala->congregacao?->nome,
            ],
            'presentes' => $presentes,
            'sessoes' => $sessoes,
            'entradas_30_dias' => InfantilCheckin::query()
                ->where('sala_id', $sala->id)
                ->where('checkin_em', '>=', $hoje->copy()->subDays(30))
                ->count(),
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
