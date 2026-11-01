<?php

namespace App\Http\Controllers\Gabinete;

use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\GabineteAgendamento;
use App\Models\Membro;
use App\Models\User;
use App\Rules\CongregacaoPermitida;
use App\Services\Gabinete\AgendaDoGabinete;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Dia, hora, nome e status. Categoria nao sai deste controller. */
class SecretariaGabineteController extends Controller
{
    private const FUSO = 'America/Cuiaba';

    public function __construct(private readonly AgendaDoGabinete $agenda) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $dia = CarbonImmutable::parse((string) $request->query('data', now(self::FUSO)->toDateString()), self::FUSO)->startOfDay();

        $agendamentos = GabineteAgendamento::query()
            ->select(['id', 'congregacao_id', 'pastor_id', 'membro_id', 'visitante_id', 'nome_livre', 'inicio_em', 'status'])
            ->when(! $usuario->veTodasCongregacoes(), fn ($q) => $q->where('congregacao_id', $usuario->congregacao_id))
            ->whereBetween('inicio_em', [$dia->utc(), $dia->addDays(7)->utc()])
            ->with(['pastor:id,name', 'membro:id,nome', 'visitante:id,nome'])
            ->orderBy('inicio_em')
            ->get();

        return inertia('Gabinete/Secretaria', [
            'data' => $dia->toDateString(),
            'agendamentos' => array_values($agendamentos->map(fn (GabineteAgendamento $a): array => [
                'id' => $a->id,
                'inicio' => $a->inicio_em->setTimezone(self::FUSO)->toIso8601String(),
                'pastor' => $a->pastor?->name,
                'pessoa' => $a->nomeDaPessoa(),
                'status' => $a->status,
                'status_rotulo' => GabineteAgendamento::STATUS[$a->status],
            ])->all()),
            'pastores' => self::pastores(),
            'membros' => Membro::query()->visiveisPara($usuario)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Membro $m): array => ['value' => (string) $m->id, 'label' => $m->nome])->all(),
            'congregacao_padrao' => $usuario->congregacao_id ?? Congregacao::sede()?->id,
        ]);
    }

    public function vagas(Request $request): JsonResponse
    {
        $dados = $request->validate(['pastor_id' => ['required', 'integer'], 'data' => ['required', 'date']]);

        return response()->json($this->agenda->vagas(self::pastor((int) $dados['pastor_id']), $dados['data']));
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'pastor_id' => ['required', 'integer'],
            'inicio_em' => ['required', 'date'],
            'tipo' => ['required', Rule::in(array_keys(GabineteAgendamento::TIPOS))],
            'membro_id' => ['nullable', 'integer'],
            'nome_livre' => ['nullable', 'string', 'max:255', 'required_without:membro_id'],
        ]);

        abort_unless(empty($dados['membro_id']) || Membro::query()->visiveisPara($request->user())->whereKey($dados['membro_id'])->exists(), 404);

        $this->agenda->marcar(self::pastor((int) $dados['pastor_id']), [
            ...array_diff_key($dados, ['pastor_id' => true]),
            'status' => 'confirmado',
        ], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Horário marcado.']);

        return back();
    }

    public function remarcar(Request $request, GabineteAgendamento $agendamento): RedirectResponse
    {
        $this->garantirAcesso($request, $agendamento);

        $dados = $request->validate(['inicio_em' => ['required', 'date']]);
        $this->agenda->remarcar($agendamento, $dados['inicio_em']);

        return back();
    }

    public function cancelar(Request $request, GabineteAgendamento $agendamento): RedirectResponse
    {
        $this->garantirAcesso($request, $agendamento);

        $this->agenda->mudarStatus($agendamento, 'cancelado');

        return back();
    }

    /** @return list<array{value: string, label: string}> */
    public static function pastores(): array
    {
        return array_values(User::permission('gabinete.visualizar')->where('ativo', true)->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $u): array => ['value' => (string) $u->id, 'label' => $u->name])->all());
    }

    public static function pastor(int $id): User
    {
        /** @var User */
        return User::permission('gabinete.visualizar')->where('ativo', true)->whereKey($id)->firstOrFail();
    }

    private function garantirAcesso(Request $request, GabineteAgendamento $agendamento): void
    {
        $usuario = $request->user();
        abort_if(! $usuario->veTodasCongregacoes() && $agendamento->congregacao_id !== $usuario->congregacao_id, 403);
    }
}
