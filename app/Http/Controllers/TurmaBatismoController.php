<?php

namespace App\Http\Controllers;

use App\Enums\StatusCandidato;
use App\Enums\StatusTurmaBatismo;
use App\Http\Requests\RegistrarBatismoRequest;
use App\Http\Requests\TurmaBatismoRequest;
use App\Models\AulaBatismo;
use App\Models\CandidatoBatismo;
use App\Models\Congregacao;
use App\Models\PresencaAulaBatismo;
use App\Models\TurmaBatismo;
use App\Services\RegistrarBatismo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Turmas de batismo: aulas, chamada de presenca e batismo em lote.
 */
class TurmaBatismoController extends Controller
{
    public function __construct(
        private readonly RegistrarBatismo $registrarBatismo,
    ) {}

    public function show(Request $request, TurmaBatismo $turma): Response
    {
        $this->garantirAcesso($request, $turma);

        $turma->load([
            'congregacao:id,nome',
            'aulas',
            'candidatos.presencas',
        ]);

        $aulas = $turma->aulas->map(fn (AulaBatismo $aula): array => [
            'id' => $aula->id,
            'data' => $aula->data->format('Y-m-d'),
            'tema' => $aula->tema,
        ])->all();

        $candidatos = $turma->candidatos->map(function (CandidatoBatismo $candidato) use ($turma): array {
            // Mapa aula => presente, para a grade de chamada montar sem N+1.
            $presencas = $candidato->presencas
                ->mapWithKeys(fn (PresencaAulaBatismo $p): array => [$p->aula_batismo_id => $p->presente])
                ->all();

            $totalAulas = $turma->aulas->count();
            $presentes = count(array_filter($presencas));

            return [
                'id' => $candidato->id,
                'nome' => $candidato->nome,
                'status' => $candidato->status->value,
                'status_rotulo' => $candidato->status->rotulo(),
                'status_tom' => $candidato->status->tom(),
                'deseja_ser_membro' => $candidato->deseja_ser_membro,
                'membro_id' => $candidato->membro_id,
                'presencas' => $presencas,
                'percentual_presenca' => $totalAulas === 0
                    ? null
                    : round($presentes / $totalAulas * 100, 1),
            ];
        })->all();

        return inertia('Batismo/TurmaShow', [
            'turma' => [
                'id' => $turma->id,
                'nome' => $turma->nome,
                'congregacao_id' => $turma->congregacao_id,
                'congregacao_nome' => $turma->congregacao?->nome,
                'professor' => $turma->professor,
                'data_inicio' => $turma->data_inicio?->format('Y-m-d'),
                'data_fim' => $turma->data_fim?->format('Y-m-d'),
                'status' => $turma->status->value,
                'status_rotulo' => $turma->status->rotulo(),
                'status_tom' => $turma->status->tom(),
                'observacoes' => $turma->observacoes,
            ],
            'aulas' => $aulas,
            'candidatos' => $candidatos,
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'opcoes' => ['status_turma' => StatusTurmaBatismo::paraSelect()],
        ]);
    }

    public function store(TurmaBatismoRequest $request): RedirectResponse
    {
        $turma = TurmaBatismo::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Turma criada.']);

        return redirect()->route('turmas-batismo.show', $turma);
    }

    public function update(TurmaBatismoRequest $request, TurmaBatismo $turma): RedirectResponse
    {
        $this->garantirAcesso($request, $turma);
        $turma->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Turma atualizada.']);

        return back();
    }

    public function destroy(Request $request, TurmaBatismo $turma): RedirectResponse
    {
        abort_unless($request->user()->can('batismo.deletar'), 403);
        $this->garantirAcesso($request, $turma);

        if ($turma->candidatos()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Esta turma tem candidatos matriculados. Encerre-a em vez de excluir.',
            ]);

            return back();
        }

        $turma->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Turma removida.']);

        return redirect()->route('batismo.index');
    }

    // ------------------------------------------------------------- Aulas

    public function guardarAula(Request $request, TurmaBatismo $turma): RedirectResponse
    {
        abort_unless($request->user()->can('batismo.editar'), 403);
        $this->garantirAcesso($request, $turma);

        $dados = $request->validate([
            'data_aula' => ['required', 'date'],
            'tema' => ['required', 'string', 'max:255'],
        ], [], ['data_aula' => 'data da aula', 'tema' => 'tema']);

        $turma->aulas()->create([
            'data' => $dados['data_aula'],
            'tema' => $dados['tema'],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aula adicionada.']);

        return back();
    }

    public function removerAula(Request $request, TurmaBatismo $turma, AulaBatismo $aula): RedirectResponse
    {
        abort_unless($request->user()->can('batismo.editar'), 403);
        $this->garantirAcesso($request, $turma);
        abort_if($aula->turma_batismo_id !== $turma->id, 404);

        $aula->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aula removida.']);

        return back();
    }

    /**
     * Chamada de uma aula — marca a turma inteira de uma vez.
     *
     * `updateOrCreate` por candidato porque a chamada e refeita a cada abertura
     * da tela; a unique (aula, candidato) garante uma linha so.
     */
    public function registrarChamada(Request $request, TurmaBatismo $turma, AulaBatismo $aula): RedirectResponse
    {
        abort_unless($request->user()->can('batismo.editar'), 403);
        $this->garantirAcesso($request, $turma);
        abort_if($aula->turma_batismo_id !== $turma->id, 404);

        $dados = $request->validate([
            'presencas' => ['array'],
            'presencas.*' => ['boolean'],
        ]);

        $presencas = $dados['presencas'] ?? [];

        DB::transaction(function () use ($turma, $aula, $presencas): void {
            foreach ($turma->candidatos()->pluck('id') as $candidatoId) {
                PresencaAulaBatismo::updateOrCreate(
                    ['aula_batismo_id' => $aula->id, 'candidato_batismo_id' => $candidatoId],
                    ['presente' => (bool) ($presencas[$candidatoId] ?? false)],
                );
            }

            // Turma com aula dada = candidatos "em aulas". Quem ja avancou
            // (aprovado, batizado, desistiu) nao volta atras.
            $turma->candidatos()
                ->where('status', StatusCandidato::Inscrito)
                ->update(['status' => StatusCandidato::EmAulas]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Chamada registrada.']);

        return back();
    }

    /** Batismo em lote dos candidatos selecionados na turma. */
    public function batizarEmLote(RegistrarBatismoRequest $request, TurmaBatismo $turma): RedirectResponse
    {
        $this->garantirAcesso($request, $turma);

        $dados = $request->validated();
        $ids = $dados['candidatos'] ?? [];

        if ($ids === []) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Selecione pelo menos um candidato.',
            ]);

            return back();
        }

        $candidatos = $turma->candidatos()
            ->whereIn('id', $ids)
            ->where('status', '!=', StatusCandidato::Batizado)
            ->with('filhos')
            ->get();

        $novosMembros = 0;

        foreach ($candidatos as $candidato) {
            $membro = $this->registrarBatismo->registrar(
                $candidato,
                $dados['batismo_local'],
                Carbon::parse($dados['batismo_data']),
                $request->user(),
            );

            if ($membro !== null) {
                $novosMembros++;
            }
        }

        $batizados = $candidatos->count();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$batizados} batismo(s) registrado(s) · {$novosMembros} novo(s) membro(s).",
        ]);

        return back();
    }

    private function garantirAcesso(Request $request, TurmaBatismo $turma): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $turma->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }
}
