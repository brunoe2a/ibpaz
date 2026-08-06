<?php

namespace App\Http\Controllers;

use App\Enums\StatusEscala;
use App\Enums\TurnoRefeicao;
use App\Http\Requests\EscalaRefeicaoRequest;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\EscalaRefeicao;
use App\Models\Membro;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Escala de refeicoes da cozinha — visao mensal.
 */
class CozinhaController extends Controller
{
    public function index(Request $request): Response
    {
        $mes = $this->mesDaTela($request);
        $congregacaoId = (string) $request->query('congregacao_id', '');

        $escalas = EscalaRefeicao::query()
            ->visiveisPara($request->user(), $congregacaoId === '' ? null : (int) $congregacaoId)
            ->doMes((int) $mes->year, (int) $mes->month)
            ->with([
                'departamento:id,nome',
                'membroResponsavel:id,nome',
                'equipe.membro:id,nome',
            ])
            ->orderBy('data')
            ->orderBy('turno')
            ->get();

        return inertia('Cozinha/Index', [
            'mes' => [
                'ano' => (int) $mes->year,
                'mes' => (int) $mes->month,
                'rotulo' => ucfirst($mes->translatedFormat('F \d\e Y')),
                'anterior' => $mes->subMonth()->format('Y-m'),
                'proximo' => $mes->addMonth()->format('Y-m'),
            ],
            // Os domingos do mês montam a grade; escalas em outros dias entram
            // como linhas extras (a igreja pode servir num sábado de evento).
            'domingos' => $this->domingosDoMes($mes),
            'escalas' => $escalas->map(fn (EscalaRefeicao $escala): array => $this->paraTela($escala))->all(),
            'filtros' => ['congregacao_id' => $congregacaoId, 'mes' => $mes->format('Y-m')],
            'congregacoes' => $this->congregacoes(),
            'departamentos' => $this->departamentosParaSelect($request),
            'membros' => $this->membrosParaSelect($request),
            'opcoes' => [
                'turnos' => TurnoRefeicao::paraSelect(),
                'status' => StatusEscala::paraSelect(),
            ],
            'estatisticas' => $this->estatisticas($escalas),
        ]);
    }

    public function store(EscalaRefeicaoRequest $request): RedirectResponse
    {
        $dados = $request->dadosDaEscala();
        $equipe = $request->input('equipe', []);

        DB::transaction(function () use ($dados, $equipe): void {
            $escala = EscalaRefeicao::create($dados);
            $this->sincronizarEquipe($escala, $equipe);
        });

        return back()->with('toast', ['type' => 'success', 'message' => 'Escala criada.']);
    }

    public function update(EscalaRefeicaoRequest $request, EscalaRefeicao $escala): RedirectResponse
    {
        $this->garantirAcesso($request, $escala);

        $dados = $request->dadosDaEscala();
        $equipe = $request->input('equipe', []);

        DB::transaction(function () use ($escala, $dados, $equipe): void {
            $escala->update($dados);
            $this->sincronizarEquipe($escala, $equipe);
        });

        return back()->with('toast', ['type' => 'success', 'message' => 'Escala atualizada.']);
    }

    public function destroy(Request $request, EscalaRefeicao $escala): RedirectResponse
    {
        abort_unless($request->user()->can('cozinha.deletar'), 403);
        $this->garantirAcesso($request, $escala);

        $escala->delete();

        return back()->with('toast', ['type' => 'success', 'message' => 'Escala removida.']);
    }

    /**
     * Sugestão de equipe: os participantes ativos do departamento responsável.
     *
     * Serve o caso real — a escala quase sempre é "o departamento X neste
     * domingo", e digitar 12 nomes que já estão cadastrados é trabalho à toa.
     */
    public function sugerirEquipe(Request $request, Departamento $departamento): JsonResponse
    {
        abort_unless($request->user()->can('cozinha.visualizar'), 403);

        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $departamento->congregacao_id !== $usuario->congregacao_id,
            403,
        );

        $membros = $departamento->participantesAtivos()
            ->with('membro:id,nome')
            ->get()
            ->map(fn ($p): array => [
                'membro_id' => $p->membro_id,
                'nome' => $p->membro?->nome,
                'funcao' => $p->funcao,
            ])
            ->all();

        return response()->json(['membros' => $membros]);
    }

    /** Escala do mês em PDF, para imprimir e fixar na cozinha. */
    public function pdfDoMes(Request $request): HttpResponse
    {
        abort_unless($request->user()->can('cozinha.visualizar'), 403);

        $mes = $this->mesDaTela($request);
        $congregacaoId = (string) $request->query('congregacao_id', '');

        $escalas = EscalaRefeicao::query()
            ->visiveisPara($request->user(), $congregacaoId === '' ? null : (int) $congregacaoId)
            ->doMes((int) $mes->year, (int) $mes->month)
            ->with(['departamento:id,nome', 'membroResponsavel:id,nome', 'equipe.membro:id,nome', 'congregacao:id,nome'])
            ->orderBy('data')
            ->orderBy('turno')
            ->get();

        return Pdf::loadView('pdf.escala-cozinha', [
            'escalas' => $escalas,
            'mesRotulo' => ucfirst($mes->translatedFormat('F \d\e Y')),
            'congregacaoNome' => $escalas->first()?->congregacao->nome ?? 'IBPaz',
        ])
            ->setPaper('a4')
            ->download('escala-cozinha-'.$mes->format('Y-m').'.pdf');
    }

    // ------------------------------------------------------------- Internos

    /**
     * Mês exibido pela tela, **sempre imutável**.
     *
     * A normalização não é preciosismo: `Carbon::createFromFormat()` devolve uma
     * data mutável e `now()` devolve imutável. Misturar os dois faz
     * `$mes->endOfMonth()` alterar o próprio `$mes` num caminho e não no outro —
     * foi assim que o cálculo dos domingos virou laço infinito.
     */
    private function mesDaTela(Request $request): CarbonImmutable
    {
        $mes = (string) $request->query('mes', '');

        if (preg_match('/^\d{4}-\d{2}$/', $mes) === 1) {
            return CarbonImmutable::createFromFormat('Y-m-d', $mes.'-01')->startOfMonth();
        }

        return CarbonImmutable::now()->startOfMonth();
    }

    /**
     * Domingos do mês.
     *
     * @return array<int, string>
     */
    private function domingosDoMes(CarbonImmutable $mes): array
    {
        $domingos = [];
        $dia = $mes->startOfMonth();
        $fim = $mes->endOfMonth();

        while ($dia->lessThanOrEqualTo($fim)) {
            if ($dia->isSunday()) {
                $domingos[] = $dia->format('Y-m-d');
            }

            $dia = $dia->addDay();
        }

        return $domingos;
    }

    /**
     * @return array<string, mixed>
     */
    private function paraTela(EscalaRefeicao $escala): array
    {
        $equipe = [];

        foreach ($escala->equipe as $integrante) {
            $equipe[] = [
                'membro_id' => $integrante->membro_id,
                'nome' => $integrante->membro?->nome,
                'funcao' => $integrante->funcao,
            ];
        }

        return [
            'id' => $escala->id,
            'congregacao_id' => $escala->congregacao_id,
            'data' => $escala->data->format('Y-m-d'),
            'turno' => $escala->turno->value,
            'turno_rotulo' => $escala->rotuloDoTurno(),
            'turno_tom' => $escala->turno->tom(),
            'departamento_id' => $escala->departamento_id,
            'departamento_nome' => $escala->departamento?->nome,
            'membro_responsavel_id' => $escala->membro_responsavel_id,
            'membro_responsavel_nome' => $escala->membroResponsavel?->nome,
            'cardapio' => $escala->cardapio,
            'observacoes' => $escala->observacoes,
            'status' => $escala->status->value,
            'status_rotulo' => $escala->status->rotulo(),
            'status_tom' => $escala->status->tom(),
            'tem_responsavel' => $escala->temResponsavel(),
            'equipe' => $equipe,
        ];
    }

    /**
     * @param  Collection<int, EscalaRefeicao>  $escalas
     * @return array<string, mixed>
     */
    private function estatisticas(Collection $escalas): array
    {
        $proxima = $escalas
            ->filter(fn (EscalaRefeicao $e): bool => ! $e->data->startOfDay()->isPast())
            ->sortBy('data')
            ->first();

        return [
            'no_mes' => $escalas->count(),
            'sem_responsavel' => $escalas
                ->filter(fn (EscalaRefeicao $e): bool => ! $e->temResponsavel())
                ->count(),
            'realizadas' => $escalas
                ->filter(fn (EscalaRefeicao $e): bool => $e->status === StatusEscala::Realizada)
                ->count(),
            'proxima' => $proxima === null ? null : [
                'data' => $proxima->data->format('d/m'),
                'turno' => $proxima->rotuloDoTurno(),
                'responsavel' => $proxima->departamento->nome
                    ?? $proxima->membroResponsavel->nome
                    ?? 'sem responsável',
            ],
        ];
    }

    /**
     * @param  array<int, array{membro_id: int|string, funcao?: string|null}>  $equipe
     */
    private function sincronizarEquipe(EscalaRefeicao $escala, array $equipe): void
    {
        $escala->equipe()->delete();

        // `unique` evita a violação da chave única quando o mesmo membro é
        // enviado duas vezes pelo formulário.
        $jaAdicionados = [];

        foreach ($equipe as $integrante) {
            $membroId = (int) $integrante['membro_id'];

            if (in_array($membroId, $jaAdicionados, true)) {
                continue;
            }

            $jaAdicionados[] = $membroId;

            $escala->equipe()->create([
                'membro_id' => $membroId,
                'funcao' => $integrante['funcao'] ?? null,
            ]);
        }
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function departamentosParaSelect(Request $request): array
    {
        $lista = [];

        foreach (
            Departamento::query()
                ->visiveisPara($request->user())
                ->where('ativo', true)
                ->orderBy('nome')
                ->get(['id', 'nome']) as $departamento
        ) {
            $lista[] = ['value' => (string) $departamento->id, 'label' => $departamento->nome];
        }

        return $lista;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function membrosParaSelect(Request $request): array
    {
        $lista = [];

        foreach (
            Membro::query()
                ->visiveisPara($request->user())
                ->presentes()
                ->orderBy('nome')
                ->get(['id', 'nome']) as $membro
        ) {
            $lista[] = ['value' => (string) $membro->id, 'label' => $membro->nome];
        }

        return $lista;
    }

    /**
     * @return Collection<int, mixed>
     */
    private function congregacoes(): Collection
    {
        return Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']);
    }

    private function garantirAcesso(Request $request, EscalaRefeicao $escala): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $escala->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }
}
