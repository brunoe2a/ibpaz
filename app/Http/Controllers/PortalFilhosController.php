<?php

namespace App\Http\Controllers;

use App\Models\Crianca;
use App\Models\CriancaResponsavel;
use App\Models\Membro;
use App\Services\Infantil\CadastroDeCriancas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Tudo parte do vinculo da ficha logada. So o responsavel principal altera. */
class PortalFilhosController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $membro = $this->fichaDe($request);

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'data_nascimento' => ['required', 'date', 'before_or_equal:today'],
            'consentimento' => ['accepted'],
        ]);

        $crianca = Crianca::create([
            'congregacao_id' => $membro->congregacao_id,
            'nome' => $dados['nome'],
            'data_nascimento' => $dados['data_nascimento'],
        ]);

        $vinculo = $crianca->responsaveis()->create(['membro_id' => $membro->id, 'principal' => true, 'pode_retirar' => true]);
        $this->registrarConsentimento($request, $crianca, $vinculo->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Criança cadastrada.']);

        return back();
    }

    public function trazer(Request $request, CadastroDeCriancas $cadastro): RedirectResponse
    {
        $criadas = $cadastro->trazerFilhos($this->fichaDe($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$criadas} criança(s) trazida(s) da ficha."]);

        return back();
    }

    public function update(Request $request, Crianca $crianca): RedirectResponse
    {
        $vinculo = $this->vinculoPrincipal($request, $crianca);

        $dados = $request->validate([
            'alergias' => ['nullable', 'string', 'max:2000'],
            'medicamentos' => ['nullable', 'string', 'max:2000'],
            'necessidades_especiais' => ['nullable', 'string', 'max:2000'],
            'autoriza_imagem' => ['required', 'boolean'],
            'consentimento' => ['accepted'],
        ]);

        unset($dados['consentimento']);
        $crianca->update($dados);

        if (! $crianca->completa()) {
            $this->registrarConsentimento($request, $crianca, $vinculo->id);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dados atualizados.']);

        return back();
    }

    public function guardarResponsavel(Request $request, Crianca $crianca): RedirectResponse
    {
        $this->vinculoPrincipal($request, $crianca);

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'telefone' => ['required', 'string', 'max:20'],
            'parentesco' => ['nullable', 'string', 'max:40'],
        ]);

        $crianca->responsaveis()->create([...$dados, 'pode_retirar' => true]);

        return back();
    }

    public function autorizar(Request $request, Crianca $crianca, CriancaResponsavel $responsavel): RedirectResponse
    {
        $vinculo = $this->vinculoPrincipal($request, $crianca);
        abort_if($responsavel->crianca_id !== $crianca->id, 404);

        $dados = $request->validate(['pode_retirar' => ['required', 'boolean']]);

        // Sem isso o principal se tiraria da lista por engano, e so a secretaria devolveria.
        abort_if($responsavel->id === $vinculo->id && ! $dados['pode_retirar'], 422);

        $responsavel->update($dados);

        return back();
    }

    private function registrarConsentimento(Request $request, Crianca $crianca, int $vinculoId): void
    {
        $crianca->update([
            'consentimento_em' => now(),
            'consentimento_por' => $request->user()->id,
            'consentimento_responsavel_id' => $vinculoId,
        ]);

        activity('infantil')->performedOn($crianca)->log('Consentimento dado pelo portal');
    }

    private function vinculoPrincipal(Request $request, Crianca $crianca): CriancaResponsavel
    {
        $vinculo = CriancaResponsavel::query()
            ->where('crianca_id', $crianca->id)
            ->where('membro_id', $this->fichaDe($request)->id)
            ->first();

        abort_if($vinculo === null, 404);
        abort_unless($vinculo->principal, 403);

        return $vinculo;
    }

    private function fichaDe(Request $request): Membro
    {
        /** @var Membro $membro */
        $membro = $request->user()->membro;

        return $membro;
    }
}
