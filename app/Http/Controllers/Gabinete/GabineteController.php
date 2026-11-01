<?php

namespace App\Http\Controllers\Gabinete;

use App\Enums\StatusTarefa;
use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\GabineteAcompanhamento;
use App\Models\GabineteAgendamento;
use App\Models\GabineteAtendimento;
use App\Models\GabineteBloqueio;
use App\Models\GabineteDisponibilidade;
use App\Models\Membro;
use App\Models\Tarefa;
use App\Models\Visitante;
use App\Services\Gabinete\AgendaDoGabinete;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Listagem nunca carrega `resumo`, `encaminhamentos` nem `motivo`: nem preview. */
class GabineteController extends Controller
{
    private const FUSO = 'America/Cuiaba';

    public function __construct(private readonly AgendaDoGabinete $agenda) {}

    public function agenda(Request $request): Response
    {
        $usuario = $request->user();
        $semana = CarbonImmutable::parse((string) $request->query('semana', now(self::FUSO)->toDateString()), self::FUSO)->startOfWeek(0);

        $agendamentos = GabineteAgendamento::query()
            ->where('pastor_id', $usuario->id)
            ->whereBetween('inicio_em', [$semana->utc(), $semana->addDays(7)->utc()])
            ->with(['membro:id,nome', 'visitante:id,nome'])
            ->orderBy('inicio_em')
            ->get();

        return inertia('Gabinete/Agenda', [
            'semana' => $semana->toDateString(),
            'anterior' => $semana->subWeek()->toDateString(),
            'seguinte' => $semana->addWeek()->toDateString(),
            'agendamentos' => array_values($agendamentos->map(fn (GabineteAgendamento $a): array => [
                'id' => $a->id,
                'inicio' => $a->inicio_em->setTimezone(self::FUSO)->toIso8601String(),
                'pessoa' => $a->nomeDaPessoa(),
                'tipo' => GabineteAgendamento::TIPOS[$a->tipo],
                'status' => $a->status,
                'status_rotulo' => GabineteAgendamento::STATUS[$a->status],
                'categoria' => GabineteAgendamento::CATEGORIAS[$a->categoria ?? ''] ?? null,
            ])->all()),
        ]);
    }

    public function disponibilidade(Request $request): Response
    {
        $usuario = $request->user();

        return inertia('Gabinete/Disponibilidade', [
            'faixas' => GabineteDisponibilidade::query()->where('pastor_id', $usuario->id)->orderBy('dia_semana')->orderBy('inicio')->get()->all(),
            'bloqueios' => GabineteBloqueio::query()->where('pastor_id', $usuario->id)->where('fim_em', '>=', now())->orderBy('inicio_em')->get()
                ->map(fn (GabineteBloqueio $b): array => [
                    'id' => $b->id,
                    'inicio' => $b->inicio_em->setTimezone(self::FUSO)->format('d/m/Y H:i'),
                    'fim' => $b->fim_em->setTimezone(self::FUSO)->format('d/m/Y H:i'),
                ])->all(),
        ]);
    }

    public function guardarFaixa(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'dia_semana' => ['required', 'integer', 'between:0,6'],
            'inicio' => ['required', 'date_format:H:i'],
            'fim' => ['required', 'date_format:H:i', 'after:inicio'],
            'duracao_minutos' => ['required', 'integer', 'min:15', 'max:240'],
        ]);

        GabineteDisponibilidade::create([...$dados, 'pastor_id' => $request->user()->id]);

        return back();
    }

    public function removerFaixa(Request $request, GabineteDisponibilidade $faixa): RedirectResponse
    {
        abort_if($faixa->pastor_id !== $request->user()->id, 404);
        $faixa->delete();

        return back();
    }

    public function guardarBloqueio(Request $request): RedirectResponse
    {
        $dados = $request->validate(['inicio' => ['required', 'date'], 'fim' => ['required', 'date', 'after:inicio']]);

        GabineteBloqueio::create([
            'pastor_id' => $request->user()->id,
            'inicio_em' => CarbonImmutable::parse($dados['inicio'], self::FUSO)->utc(),
            'fim_em' => CarbonImmutable::parse($dados['fim'], self::FUSO)->utc(),
        ]);

        return back();
    }

    public function removerBloqueio(Request $request, GabineteBloqueio $bloqueio): RedirectResponse
    {
        abort_if($bloqueio->pastor_id !== $request->user()->id, 404);
        $bloqueio->delete();

        return back();
    }

    public function mudarAgendamento(Request $request, GabineteAgendamento $agendamento): RedirectResponse
    {
        abort_if($agendamento->pastor_id !== $request->user()->id, 404);

        $dados = $request->validate(['status' => ['required', Rule::in(['confirmado', 'realizado', 'cancelado', 'faltou'])]]);
        $this->agenda->mudarStatus($agendamento, $dados['status']);

        return back();
    }

    public function atendimentos(Request $request): Response
    {
        $usuario = $request->user();
        $hoje = now(self::FUSO);

        return inertia('Gabinete/Atendimentos', [
            'atendimentos' => GabineteAtendimento::query()->visiveisPara($usuario)
                ->select(['id', 'autor_id', 'membro_id', 'visitante_id', 'nome_livre', 'data', 'tipo', 'compartilhado'])
                ->with(['membro:id,nome', 'visitante:id,nome'])
                ->orderByDesc('data')
                ->paginate(30)
                ->through(fn (GabineteAtendimento $a): array => [
                    'id' => $a->id,
                    'data' => $a->data->toDateString(),
                    'pessoa' => $a->nomeDaPessoa(),
                    'tipo' => GabineteAgendamento::TIPOS[$a->tipo] ?? $a->tipo,
                    'compartilhado' => $a->compartilhado,
                    'meu' => $a->autor_id === $usuario->id,
                ]),
            // So contagem: nada de nome em numero do mes.
            'mes' => GabineteAtendimento::query()->where('autor_id', $usuario->id)
                ->where('data', '>=', $hoje->copy()->startOfMonth()->toDateString())
                ->selectRaw('tipo, COUNT(*) AS total')->groupBy('tipo')->pluck('total', 'tipo')->all(),
            'tipos' => collect(GabineteAgendamento::TIPOS)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
        ]);
    }

    public function guardarAtendimento(Request $request): RedirectResponse
    {
        $dados = $this->validarAtendimento($request);

        if ($request->filled('agendamento_id')) {
            $agendamento = GabineteAgendamento::query()->where('pastor_id', $request->user()->id)->findOrFail($request->integer('agendamento_id'));
            $dados['agendamento_id'] = $agendamento->id;
        }

        $atendimento = GabineteAtendimento::create([
            ...$dados,
            'data' => $dados['data_atendimento'],
            ...$this->pessoaDoPedido($request),
            'autor_id' => $request->user()->id,
            'compartilhado' => false,
        ]);

        return redirect()->route('gabinete.atendimentos.show', $atendimento);
    }

    public function verAtendimento(Request $request, GabineteAtendimento $atendimento): Response
    {
        Gate::authorize('view', $atendimento);
        $this->registrarLeitura($atendimento, 'Leu atendimento');
        $autor = $atendimento->autor_id === $request->user()->id;

        return inertia('Gabinete/Atendimento', [
            'atendimento' => [
                ...$atendimento->only(['id', 'tipo', 'compartilhado', 'responsavel_presente', 'resumo', 'encaminhamentos']),
                'data' => $atendimento->data->toDateString(),
                'pessoa' => $atendimento->nomeDaPessoa(),
                'autor' => $autor,
            ],
            'tipos' => collect(GabineteAgendamento::TIPOS)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
        ]);
    }

    public function atualizarAtendimento(Request $request, GabineteAtendimento $atendimento): RedirectResponse
    {
        Gate::authorize('update', $atendimento);

        $dados = $this->validarAtendimento($request);

        // Compartilhar e uma decisao por vez, nunca efeito colateral de salvar.
        if ($request->boolean('compartilhado') && ! $atendimento->compartilhado) {
            $request->validate(['confirmar_compartilhamento' => ['accepted']]);
        }

        $atendimento->update([...$dados, 'data' => $dados['data_atendimento'], 'compartilhado' => $request->boolean('compartilhado')]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Atendimento salvo.']);

        return back();
    }

    public function imprimir(GabineteAtendimento $atendimento): HttpResponse
    {
        Gate::authorize('imprimir', $atendimento);
        $this->registrarLeitura($atendimento, 'Imprimiu atendimento');

        return Pdf::loadView('pdf.atendimento-gabinete', [
            'atendimento' => $atendimento,
            'pessoa' => $atendimento->nomeDaPessoa(),
        ])->setPaper('a4')->stream("atendimento-{$atendimento->id}.pdf");
    }

    /** O titulo e do pastor: nada do texto do atendimento vai para a tarefa. */
    public function criarTarefa(Request $request, GabineteAtendimento $atendimento): RedirectResponse
    {
        Gate::authorize('update', $atendimento);
        $usuario = $request->user();

        $dados = $request->validate(['titulo' => ['required', 'string', 'max:255'], 'prazo' => ['nullable', 'date']]);

        Tarefa::create([
            ...$dados,
            'congregacao_id' => $usuario->congregacao_id ?? Congregacao::sede()?->id,
            'tipo' => 'pastoral',
            'status' => StatusTarefa::AFazer,
            'prioridade' => 'media',
            'responsavel_id' => $usuario->id,
            'criado_por' => $usuario->id,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tarefa criada.']);

        return back();
    }

    /** Linha do tempo so com o que quem le pode ver. Sem texto: abrir e que registra. */
    public function pessoa(Request $request, string $tipo, int $id): Response
    {
        abort_unless(in_array($tipo, ['membro', 'visitante'], true), 404);
        $coluna = "{$tipo}_id";
        $pessoa = $tipo === 'membro' ? Membro::query()->visiveisPara($request->user())->findOrFail($id) : Visitante::query()->visiveisPara($request->user())->findOrFail($id);

        activity('gabinete')->log('Abriu o histórico de uma pessoa');

        return inertia('Gabinete/Pessoa', [
            'nome' => $pessoa->nome,
            'atendimentos' => array_values(GabineteAtendimento::query()->visiveisPara($request->user())->where($coluna, $id)
                ->select(['id', 'data', 'tipo', 'compartilhado'])->orderByDesc('data')->get()
                ->map(fn (GabineteAtendimento $a): array => [
                    'id' => $a->id,
                    'data' => $a->data->toDateString(),
                    'tipo' => GabineteAgendamento::TIPOS[$a->tipo] ?? $a->tipo,
                ])->all()),
        ]);
    }

    public function acompanhamentos(Request $request): Response
    {
        return inertia('Gabinete/Acompanhamentos', [
            'acompanhamentos' => array_values(GabineteAcompanhamento::query()->visiveisPara($request->user())
                ->select(['id', 'autor_id', 'membro_id', 'visitante_id', 'nome_livre', 'inicio', 'status', 'proximo_contato_em', 'compartilhado'])
                ->with(['membro:id,nome', 'visitante:id,nome'])
                ->orderByRaw("CASE WHEN status = 'ativo' THEN 0 ELSE 1 END")
                ->orderBy('proximo_contato_em')
                ->get()
                ->map(fn (GabineteAcompanhamento $a): array => [
                    'id' => $a->id,
                    'pessoa' => $a->nomeDaPessoa(),
                    'status' => $a->status,
                    'proximo_contato_em' => $a->proximo_contato_em?->toDateString(),
                    'meu' => $a->autor_id === $request->user()->id,
                ])->all()),
        ]);
    }

    public function guardarAcompanhamento(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'motivo' => ['nullable', 'string', 'max:5000'],
            'proximo_contato_em' => ['nullable', 'date'],
        ]);

        GabineteAcompanhamento::create([
            ...$dados,
            ...$this->pessoaDoPedido($request),
            'autor_id' => $request->user()->id,
            'inicio' => now(self::FUSO)->toDateString(),
        ]);

        return back();
    }

    public function atualizarAcompanhamento(Request $request, GabineteAcompanhamento $acompanhamento): RedirectResponse
    {
        Gate::authorize('update', $acompanhamento);

        $dados = $request->validate([
            'status' => ['required', Rule::in(['ativo', 'pausado', 'encerrado'])],
            'proximo_contato_em' => ['nullable', 'date'],
        ]);

        $acompanhamento->update([...$dados, 'fim' => $dados['status'] === 'encerrado' ? now(self::FUSO)->toDateString() : null]);

        return back();
    }

    /** @return array<string, mixed> */
    private function validarAtendimento(Request $request): array
    {
        return $request->validate([
            'data_atendimento' => ['required', 'date'],
            'tipo' => ['required', Rule::in(array_keys(GabineteAgendamento::TIPOS))],
            'responsavel_presente' => ['boolean'],
            'resumo' => ['nullable', 'string', 'max:20000'],
            'encaminhamentos' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    /** @return array{membro_id?: int, visitante_id?: int, nome_livre?: string} */
    private function pessoaDoPedido(Request $request): array
    {
        $dados = $request->validate([
            'pessoa_tipo' => ['nullable', Rule::in(['membro', 'visitante'])],
            'pessoa_id' => ['nullable', 'integer', 'required_with:pessoa_tipo'],
            'nome_livre' => ['nullable', 'string', 'max:255', 'required_without:pessoa_tipo'],
        ]);

        if (blank($dados['pessoa_tipo'] ?? null)) {
            return ['nome_livre' => (string) $dados['nome_livre']];
        }

        $consulta = $dados['pessoa_tipo'] === 'membro' ? Membro::query() : Visitante::query();
        abort_unless($consulta->visiveisPara($request->user())->whereKey($dados['pessoa_id'])->exists(), 404);

        return $dados['pessoa_tipo'] === 'membro' ? ['membro_id' => (int) $dados['pessoa_id']] : ['visitante_id' => (int) $dados['pessoa_id']];
    }

    private function registrarLeitura(GabineteAtendimento $atendimento, string $descricao): void
    {
        activity('gabinete')->performedOn($atendimento)->log($descricao);
    }
}
