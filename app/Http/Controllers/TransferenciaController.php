<?php

namespace App\Http\Controllers;

use App\Enums\FormaEntrada;
use App\Http\Requests\TransferenciaSaidaRequest;
use App\Models\Membro;
use App\Models\TransferenciaSaida;
use App\Services\RegistrarTransferenciaDeSaida;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Transferencias — entradas (membros que vieram de outra igreja) e saidas
 * (membros que foram para outra igreja, com carta em PDF).
 */
class TransferenciaController extends Controller
{
    public function __construct(
        private readonly RegistrarTransferenciaDeSaida $registrarSaida,
    ) {}

    public function index(Request $request): Response
    {
        $filtros = [
            'busca' => trim((string) $request->query('busca', '')),
            'de' => (string) $request->query('de', ''),
            'ate' => (string) $request->query('ate', ''),
        ];

        $entradas = Membro::query()
            ->visiveisPara($request->user())
            ->where('forma_entrada', FormaEntrada::Transferencia)
            ->when($filtros['busca'] !== '', fn ($q) => $q->where('nome', 'like', '%'.$filtros['busca'].'%'))
            ->when($filtros['de'] !== '', fn ($q) => $q->whereDate('data_recebimento', '>=', $filtros['de']))
            ->when($filtros['ate'] !== '', fn ($q) => $q->whereDate('data_recebimento', '<=', $filtros['ate']))
            ->orderByDesc('data_recebimento')
            ->limit(200)
            ->get()
            ->map(fn (Membro $membro): array => [
                'id' => $membro->id,
                'nome' => $membro->nome,
                'igreja' => $membro->igreja_anterior_nome,
                'cidade' => $membro->igreja_anterior_cidade,
                'estado' => $membro->igreja_anterior_estado,
                'data' => $membro->data_recebimento?->format('Y-m-d'),
                'status_rotulo' => $membro->status->rotulo(),
                'status_tom' => $membro->status->tom(),
            ])
            ->all();

        $saidas = TransferenciaSaida::query()
            ->deMembrosVisiveisPara($request->user())
            ->with('membro:id,nome')
            ->when($filtros['busca'] !== '', fn ($q) => $q->whereHas(
                'membro',
                fn (Builder $m) => $m->where('nome', 'like', '%'.$filtros['busca'].'%')
            ))
            ->when($filtros['de'] !== '', fn ($q) => $q->whereDate('data', '>=', $filtros['de']))
            ->when($filtros['ate'] !== '', fn ($q) => $q->whereDate('data', '<=', $filtros['ate']))
            ->orderByDesc('data')
            ->limit(200)
            ->get()
            ->map(fn (TransferenciaSaida $t): array => [
                'id' => $t->id,
                'membro_id' => $t->membro_id,
                'nome' => $t->membro?->nome,
                'igreja' => $t->igreja_destino,
                'cidade' => $t->cidade_destino,
                'estado' => $t->estado_destino,
                'data' => $t->data->format('Y-m-d'),
                'observacoes' => $t->observacoes,
            ])
            ->all();

        return inertia('Transferencias/Index', [
            'entradas' => $entradas,
            'saidas' => $saidas,
            'filtros' => $filtros,
            'estatisticas' => [
                'entradas_no_ano' => Membro::query()
                    ->visiveisPara($request->user())
                    ->where('forma_entrada', FormaEntrada::Transferencia)
                    ->whereYear('data_recebimento', now()->year)
                    ->count(),
                'saidas_no_ano' => TransferenciaSaida::query()
                    ->deMembrosVisiveisPara($request->user())
                    ->whereYear('data', now()->year)
                    ->count(),
                'total_entradas' => count($entradas),
                'total_saidas' => count($saidas),
            ],
        ]);
    }

    /** "Transferir membro" — a partir do perfil do membro. */
    public function registrarSaida(TransferenciaSaidaRequest $request, Membro $membro): RedirectResponse
    {
        $this->garantirAcesso($request, $membro);

        $dados = $request->validated();

        $this->registrarSaida->registrar(
            $membro,
            $dados['igreja_destino'],
            $dados['cidade_destino'] ?? null,
            $dados['estado_destino'] ?? null,
            Carbon::parse($dados['data_transferencia']),
            $dados['observacoes'] ?? null,
            $request->user(),
        );

        // O `->with('transferencia_id', $transferencia->id)` que acompanhava
        // este toast saiu junto: nada em `resources/js` (nem em teste algum)
        // lia essa chave — a tela imprime a carta pelo link da propria linha
        // da listagem (`transferenciasRoutes.carta.url(...)`), nao pelo flash.
        // Era um dado que nunca chegou a lugar nenhum, pelo mesmo motivo que o
        // toast nao chegava.
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Transferência registrada. A carta já pode ser impressa.',
        ]);

        return back();
    }

    /** Carta de transferencia em PDF. */
    public function carta(Request $request, TransferenciaSaida $transferencia): HttpResponse
    {
        $transferencia->load('membro.congregacao');

        abort_if($transferencia->membro === null, 404);
        $this->garantirAcesso($request, $transferencia->membro);
        abort_unless($request->user()->can('transferencias.visualizar'), 403);

        activity('transferencia')
            ->performedOn($transferencia->membro)
            ->causedBy($request->user())
            ->log('Carta de transferência impressa');

        return Pdf::loadView('pdf.carta-transferencia', ['transferencia' => $transferencia])
            ->setPaper('a4')
            ->download('carta-transferencia-'.$transferencia->id.'.pdf');
    }

    private function garantirAcesso(Request $request, Membro $membro): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $membro->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }
}
