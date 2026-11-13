<?php

namespace App\Http\Controllers;

use App\Enums\TipoProgramacao;
use App\Models\Programacao;
use App\Models\ProgramacaoResponsavel;
use App\Models\ProgramacaoSerie;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\GerarOcorrencias;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** O que a agenda acrescenta ao calendario: series e responsaveis por culto. */
class AgendaController extends Controller
{
    public function guardarSerie(Request $request, GerarOcorrencias $ocorrencias): RedirectResponse
    {
        $congregacao = $request->integer('congregacao_id');

        $dados = $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'titulo' => ['required', 'string', 'max:255'],
            'tipo' => ['required', Rule::enum(TipoProgramacao::class)],
            'frequencia' => ['required', Rule::in(['semanal', 'quinzenal', 'mensal'])],
            'dia_semana' => ['required', 'integer', 'between:0,6'],
            'semana_do_mes' => ['nullable', 'integer', 'between:1,5', 'required_if:frequencia,mensal'],
            'hora_inicio' => ['nullable', 'date_format:H:i'],
            'hora_fim' => ['nullable', 'date_format:H:i', 'after:hora_inicio'],
            'local' => ['nullable', 'string', 'max:255'],
            'departamento_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('departamentos', $congregacao)],
            'setor_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('setores', $congregacao)],
            'visibilidade' => ['nullable', Rule::in(['publica', 'lideranca', 'interna'])],
            'inicio' => ['required', 'date'],
            'fim' => ['nullable', 'date', 'after:inicio'],
        ]);

        // Vazio vale o padrao da coluna: publica, como no formulario de programacao.
        $dados['visibilidade'] ??= 'publica';

        $serie = ProgramacaoSerie::create($dados);
        $criadas = $ocorrencias->gerar($serie);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Série criada, com {$criadas} datas na agenda."]);

        return back();
    }

    /** Encerrar tira da agenda so o que ainda vai acontecer: o passado e historico. */
    public function encerrarSerie(Request $request, ProgramacaoSerie $serie): RedirectResponse
    {
        $usuario = $request->user();
        abort_if(! $usuario->veTodasCongregacoes() && $serie->congregacao_id !== $usuario->congregacao_id, 403);

        $serie->update(['ativa' => false]);
        $serie->ocorrencias()
            ->where('data_inicio', '>=', now('America/Cuiaba')->toDateString())
            ->where('editada_manualmente', false)
            ->get()
            ->each(fn (Programacao $ocorrencia) => $ocorrencia->delete());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Série encerrada.']);

        return back();
    }

    public function guardarResponsavel(Request $request, Programacao $programacao): RedirectResponse
    {
        $this->garantirAcesso($request, $programacao);

        $dados = $request->validate([
            'funcao' => ['required', Rule::in(array_keys(ProgramacaoResponsavel::FUNCOES))],
            'membro_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('membros', $programacao->congregacao_id)],
            'departamento_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('departamentos', $programacao->congregacao_id)],
            'nome_livre' => ['nullable', 'string', 'max:255', 'required_without_all:membro_id,departamento_id'],
        ]);

        $programacao->responsaveis()->create($dados);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Responsável adicionado.']);

        return back();
    }

    public function removerResponsavel(Request $request, Programacao $programacao, ProgramacaoResponsavel $responsavel): RedirectResponse
    {
        $this->garantirAcesso($request, $programacao);
        abort_if($responsavel->programacao_id !== $programacao->id, 404);

        $responsavel->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Responsável removido.']);

        return back();
    }

    private function garantirAcesso(Request $request, Programacao $programacao): void
    {
        $usuario = $request->user();

        abort_if(! $usuario->veTodasCongregacoes() && $programacao->congregacao_id !== $usuario->congregacao_id, 403);
    }
}
