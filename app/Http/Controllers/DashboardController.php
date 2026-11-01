<?php

namespace App\Http\Controllers;

use App\Models\Congregacao;
use App\Models\Tarefa;
use App\Models\User;
use App\Services\MuralDoUsuario;
use App\Services\PainelDaIgreja;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

/**
 * Dashboard inicial.
 *
 * Cada bloco só é calculado quando o usuário pode vê-lo — quem não tem
 * `manutencao.visualizar` não paga a query dos chamados nem recebe o dado.
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly PainelDaIgreja $painel,
        private readonly MuralDoUsuario $mural,
    ) {}

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $usuario = $request->user();

        if ($usuario->ehSomenteMembro()) {
            return redirect()->route('portal.index');
        }

        $congregacaoId = $this->congregacaoDoFiltro($request, $usuario);

        $blocos = [
            'membros' => null,
            'crescimento' => null,
            'formas_entrada' => null,
            'departamentos' => null,
            'eventos_financeiro' => null,
            'batismo' => null,
            'manutencao' => null,
            'aniversariantes' => null,
            'proximas_programacoes' => null,
            'proxima_escala' => null,
            'ultimos_chamados' => null,
            'patrimonio' => null,
            'visitantes_mes' => null,
            'tesouraria' => null,
            'ebd_presentes' => null,
            'pgs_pendentes' => null,
            'criancas_presentes' => null,
        ];

        if ($usuario->can('membros.visualizar')) {
            $blocos['membros'] = $this->painel->indicadoresDeMembros($usuario, $congregacaoId);
            $blocos['crescimento'] = $this->painel->crescimentoDeMembros($usuario, $congregacaoId);
            $blocos['formas_entrada'] = $this->painel->membrosPorFormaDeEntrada($usuario, $congregacaoId);
            $blocos['aniversariantes'] = $this->painel->aniversariantes($usuario, $congregacaoId);
        }

        if ($usuario->can('batismo.visualizar')) {
            $blocos['batismo'] = $this->painel->indicadoresDeBatismo($usuario, $congregacaoId);
        }

        if ($usuario->can('departamentos.visualizar')) {
            $blocos['departamentos'] = $this->painel->participantesPorDepartamento($usuario, $congregacaoId);
        }

        if ($usuario->can('eventos.visualizar')) {
            $blocos['eventos_financeiro'] = $this->painel->financeiroDosEventos($usuario, $congregacaoId);
        }

        if ($usuario->can('calendario.visualizar')) {
            $blocos['proximas_programacoes'] = $this->painel->proximasProgramacoes($usuario, $congregacaoId);
        }

        if ($usuario->can('cozinha.visualizar')) {
            $blocos['proxima_escala'] = $this->painel->proximaEscalaDaCozinha($usuario, $congregacaoId);
        }

        if ($usuario->can('manutencao.visualizar')) {
            $blocos['manutencao'] = $this->painel->indicadoresDeManutencao($usuario, $congregacaoId);
            $blocos['ultimos_chamados'] = $this->painel->ultimosChamados($usuario, $congregacaoId);
        }

        if ($usuario->can('patrimonio.visualizar')) {
            $blocos['patrimonio'] = $this->painel->patrimonio($usuario);
        }

        if ($usuario->can('visitantes.visualizar')) {
            $blocos['visitantes_mes'] = $this->painel->visitantesDoMes($usuario, $congregacaoId);
        }

        if ($usuario->can('financeiro.visualizar')) {
            $blocos['tesouraria'] = $this->painel->tesouraria($usuario, $congregacaoId);
        }

        if ($usuario->can('ebd.visualizar')) {
            $blocos['ebd_presentes'] = $this->painel->presentesNaEbd($usuario, $congregacaoId);
        }

        if ($usuario->can('pequenos-grupos.visualizar')) {
            $blocos['pgs_pendentes'] = $this->painel->pgsPendentes($usuario, $congregacaoId);
        }

        if ($usuario->can('infantil.visualizar')) {
            $blocos['criancas_presentes'] = $this->painel->criancasPresentes($usuario, $congregacaoId);
        }

        return inertia('Dashboard', [
            ...$blocos,
            'saudacao' => $this->saudacao($usuario->name),
            'recados' => $this->mural->recados($usuario, 3),
            'minhas_tarefas' => array_values(Tarefa::query()
                ->where('responsavel_id', $usuario->id)
                ->abertas()
                ->orderBy('prazo')
                ->limit(5)
                ->get(['id', 'titulo', 'prazo'])
                ->map(fn (Tarefa $tarefa): array => [
                    'id' => $tarefa->id,
                    'titulo' => $tarefa->titulo,
                    'prazo' => $tarefa->prazo?->format('Y-m-d'),
                ])
                ->all()),
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'filtros' => ['congregacao_id' => $congregacaoId === null ? '' : (string) $congregacaoId],
        ]);
    }

    /**
     * Congregação do filtro — respeitando o vínculo do usuário.
     *
     * Quem está preso a uma congregação não escolhe: o valor da querystring é
     * ignorado, porque o recorte dele é fixo.
     */
    private function congregacaoDoFiltro(Request $request, User $usuario): ?int
    {
        if (! $usuario->veTodasCongregacoes()) {
            return null;
        }

        $valor = (string) $request->query('congregacao_id', '');

        return $valor === '' ? null : (int) $valor;
    }

    private function saudacao(string $nome): string
    {
        $hora = (int) now()->format('H');
        $primeiroNome = explode(' ', trim($nome))[0];

        $periodo = match (true) {
            $hora < 12 => 'Bom dia',
            $hora < 18 => 'Boa tarde',
            default => 'Boa noite',
        };

        return "{$periodo}, {$primeiroNome}";
    }
}
