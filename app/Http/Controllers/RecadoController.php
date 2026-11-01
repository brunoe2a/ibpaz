<?php

namespace App\Http\Controllers;

use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\Recado;
use App\Rules\CongregacaoPermitida;
use App\Support\TextoRico;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RecadoController extends Controller
{
    public function index(Request $request): Response
    {
        $usuario = $request->user();

        return inertia('Comunicacao/Recados', [
            'recados' => $this->visiveis($request)
                ->withCount('leitores')
                ->orderByDesc('fixado')
                ->orderByDesc('inicio_em')
                ->paginate(20)
                ->through(fn (Recado $recado): array => [
                    ...$recado->only(['id', 'titulo', 'corpo', 'fixado', 'congregacao_id', 'publico', 'leitores_count']),
                    'inicio_em' => $recado->inicio_em->format('Y-m-d'),
                    'fim_em' => $recado->fim_em?->format('Y-m-d'),
                ]),
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'departamentos' => Departamento::query()
                ->visiveisPara($usuario)
                ->orderBy('nome')
                ->get(['id', 'nome'])
                ->map(fn (Departamento $d): array => ['value' => (string) $d->id, 'label' => $d->nome])
                ->all(),
            'congregacao_padrao' => $usuario->congregacao_id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Recado::create([...$this->validar($request), 'autor_id' => $request->user()->id]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Recado publicado.']);

        return back();
    }

    public function update(Request $request, Recado $recado): RedirectResponse
    {
        $this->garantirAcesso($request, $recado);

        $recado->update($this->validar($request));
        // Conteudo novo volta a contar como nao lido.
        $recado->leitores()->detach();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Recado atualizado.']);

        return back();
    }

    public function destroy(Request $request, Recado $recado): RedirectResponse
    {
        $this->garantirAcesso($request, $recado);

        $recado->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Recado removido.']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validar(Request $request): array
    {
        $dados = $request->validate([
            'titulo' => ['required', 'string', 'max:200'],
            'corpo' => ['required', 'string', 'max:50000'],
            'congregacao_id' => ['nullable', 'integer', new CongregacaoPermitida($request->user())],
            'departamento_ids' => ['array'],
            'departamento_ids.*' => ['integer'],
            'inicio_em' => ['required', 'date'],
            'fim_em' => ['nullable', 'date', 'after_or_equal:inicio_em'],
            'fixado' => ['boolean'],
        ]);

        $corpo = TextoRico::limpar($dados['corpo']);

        if ($corpo === null) {
            throw ValidationException::withMessages(['corpo' => 'Escreva o recado.']);
        }

        return [
            'titulo' => $dados['titulo'],
            'corpo' => $corpo,
            'congregacao_id' => $request->user()->veTodasCongregacoes()
                ? ($dados['congregacao_id'] ?? null)
                : $request->user()->congregacao_id,
            'publico' => ['departamento_ids' => array_map('intval', $dados['departamento_ids'] ?? [])],
            'inicio_em' => $dados['inicio_em'],
            'fim_em' => $dados['fim_em'] ?? null,
            'fixado' => (bool) ($dados['fixado'] ?? false),
        ];
    }

    /** @return Builder<Recado> */
    private function visiveis(Request $request): Builder
    {
        $usuario = $request->user();

        return Recado::query()->when(! $usuario->veTodasCongregacoes(), fn (Builder $consulta) => $consulta
            ->where(fn (Builder $alvo) => $alvo->whereNull('congregacao_id')->orWhere('congregacao_id', $usuario->congregacao_id)));
    }

    private function garantirAcesso(Request $request, Recado $recado): void
    {
        $usuario = $request->user();

        abort_if(! $usuario->veTodasCongregacoes() && $recado->congregacao_id !== $usuario->congregacao_id, 403);
    }
}
