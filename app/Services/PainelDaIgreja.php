<?php

namespace App\Services;

use App\Enums\FormaEntrada;
use App\Enums\PrioridadeChamado;
use App\Enums\StatusCandidato;
use App\Enums\StatusChamado;
use App\Enums\StatusMembro;
use App\Enums\TipoMovimentoEvento;
use App\Models\Bem;
use App\Models\CandidatoBatismo;
use App\Models\ChamadoManutencao;
use App\Models\ContaFinanceira;
use App\Models\ContaPagar;
use App\Models\Departamento;
use App\Models\DepartamentoParticipante;
use App\Models\EbdAula;
use App\Models\EbdPresenca;
use App\Models\EscalaRefeicao;
use App\Models\Evento;
use App\Models\InfantilCheckin;
use App\Models\Lancamento;
use App\Models\Membro;
use App\Models\Programacao;
use App\Models\User;
use App\Models\Visitante;
use App\Models\VisitanteVisita;
use App\Services\Financeiro\LivroCaixa;
use App\Services\Patrimonio\CadastroDeBens;
use App\Services\Pg\RelatoriosDePg;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Números do dashboard.
 *
 * Cada bloco é calculado por um método próprio porque o controller só monta os
 * que o usuário pode ver — quem não tem `manutencao.visualizar` não deve nem
 * pagar a query dos chamados.
 *
 * O cache é curto (5 min) e tem a congregação na chave: o dashboard é a tela
 * mais aberta do sistema e nenhum desses números muda de minuto em minuto.
 */
class PainelDaIgreja
{
    private const MINUTOS_DE_CACHE = 5;

    /**
     * Cache curto por bloco, com a congregação na chave.
     *
     * O retorno é `mixed` de propósito: o `remember()` do Laravel não consegue
     * inferir o tipo de uma closure genérica, e forçar um template aqui só
     * geraria ruído — cada chamador já sabe o formato que pediu.
     *
     * @param  \Closure(): mixed  $calcular
     */
    private function comCache(string $chave, User $usuario, ?int $congregacaoId, \Closure $calcular): mixed
    {
        $escopo = $usuario->veTodasCongregacoes()
            ? ($congregacaoId ?? 'todas')
            : $usuario->congregacao_id;

        return Cache::remember(
            "painel:{$chave}:{$escopo}",
            now()->addMinutes(self::MINUTOS_DE_CACHE),
            $calcular,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function indicadoresDeMembros(User $usuario, ?int $congregacaoId): array
    {
        return $this->comCache('membros', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): array {
            $base = fn (): Builder => Membro::query()->visiveisPara($usuario, $congregacaoId);

            $ativos = (clone $base())->where('status', StatusMembro::Ativo)->count();

            // "Delta vs. mês anterior" = quantos entraram no mês passado. Com
            // o cadastro sendo alimentado aos poucos, comparar o total de dois
            // meses daria um número sem sentido.
            $mesPassado = CarbonImmutable::now()->subMonth();
            $novosNoMesPassado = (clone $base())
                ->whereYear('created_at', $mesPassado->year)
                ->whereMonth('created_at', $mesPassado->month)
                ->count();

            $novosNesteMes = (clone $base())
                ->whereYear('created_at', now()->year)
                ->whereMonth('created_at', now()->month)
                ->count();

            return [
                'ativos' => $ativos,
                'novos_no_mes' => $novosNesteMes,
                'delta' => $novosNesteMes - $novosNoMesPassado,
                'batizados_no_ano' => (clone $base())
                    ->where('forma_entrada', FormaEntrada::Batismo)
                    ->whereYear('batismo_data', now()->year)
                    ->count(),
            ];
        });
    }

    /**
     * Crescimento de membros nos últimos 12 meses.
     *
     * @return array<string, mixed>
     */
    public function crescimentoDeMembros(User $usuario, ?int $congregacaoId): array
    {
        return $this->comCache('crescimento', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): array {
            $rotulos = [];
            $valores = [];
            $mes = CarbonImmutable::now()->startOfMonth()->subMonths(11);

            for ($i = 0; $i < 12; $i++) {
                $rotulos[] = ucfirst($mes->translatedFormat('M/y'));

                $valores[] = Membro::query()
                    ->visiveisPara($usuario, $congregacaoId)
                    ->whereYear('created_at', $mes->year)
                    ->whereMonth('created_at', $mes->month)
                    ->count();

                $mes = $mes->addMonth();
            }

            return ['rotulos' => $rotulos, 'valores' => $valores];
        });
    }

    /**
     * Membros por forma de entrada (rosca).
     *
     * @return array<string, mixed>
     */
    public function membrosPorFormaDeEntrada(User $usuario, ?int $congregacaoId): array
    {
        return $this->comCache('formas-entrada', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): array {
            $rotulos = [];
            $valores = [];

            foreach (FormaEntrada::cases() as $forma) {
                $rotulos[] = $forma->rotulo();
                $valores[] = Membro::query()
                    ->visiveisPara($usuario, $congregacaoId)
                    ->where('forma_entrada', $forma)
                    ->count();
            }

            return ['rotulos' => $rotulos, 'valores' => $valores];
        });
    }

    /**
     * Top 10 departamentos por participantes ativos.
     *
     * @return array<string, mixed>
     */
    public function participantesPorDepartamento(User $usuario, ?int $congregacaoId): array
    {
        return $this->comCache('departamentos', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): array {
            $linhas = DepartamentoParticipante::query()
                ->ativos()
                ->whereIn(
                    'departamento_id',
                    Departamento::query()
                        ->visiveisPara($usuario, $congregacaoId)
                        ->select('id'),
                )
                ->with('departamento:id,nome')
                ->get()
                ->groupBy('departamento_id')
                ->map(fn ($grupo): array => [
                    'nome' => $grupo->first()->departamento->nome ?? '—',
                    'total' => $grupo->count(),
                ])
                ->sortByDesc('total')
                ->take(10)
                ->values();

            return [
                'rotulos' => $linhas->pluck('nome')->all(),
                'valores' => $linhas->pluck('total')->all(),
            ];
        });
    }

    /**
     * Receita × despesa por evento do ano.
     *
     * @return array<string, mixed>
     */
    public function financeiroDosEventos(User $usuario, ?int $congregacaoId): array
    {
        return $this->comCache('eventos-financeiro', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): array {
            $eventos = Evento::query()
                ->visiveisPara($usuario, $congregacaoId)
                ->whereYear('data_inicio', now()->year)
                ->withSum(
                    ['movimentos as entradas' => fn (Builder $q) => $q->where('tipo', TipoMovimentoEvento::Entrada->value)],
                    'valor',
                )
                ->withSum(
                    ['movimentos as saidas' => fn (Builder $q) => $q->where('tipo', TipoMovimentoEvento::Saida->value)],
                    'valor',
                )
                ->orderBy('data_inicio')
                ->limit(12)
                ->get();

            return [
                'rotulos' => $eventos->pluck('nome')->all(),
                'entradas' => $eventos->map(fn (Evento $e): float => round((float) $e->entradas, 2))->all(),
                'saidas' => $eventos->map(fn (Evento $e): float => round((float) $e->saidas, 2))->all(),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function indicadoresDeBatismo(User $usuario, ?int $congregacaoId): array
    {
        return $this->comCache('batismo', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): array {
            return [
                'em_aulas' => CandidatoBatismo::query()
                    ->visiveisPara($usuario, $congregacaoId)
                    ->where('status', StatusCandidato::EmAulas)
                    ->count(),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function indicadoresDeManutencao(User $usuario, ?int $congregacaoId): array
    {
        return $this->comCache('manutencao', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): array {
            $base = fn (): Builder => ChamadoManutencao::query()->visiveisPara($usuario, $congregacaoId);

            return [
                'abertos' => (clone $base())->emAberto()->count(),
                'urgentes' => (clone $base())
                    ->emAberto()
                    ->where('prioridade', PrioridadeChamado::Urgente)
                    ->count(),
                'concluidos_no_mes' => (clone $base())
                    ->where('status', StatusChamado::Concluido)
                    ->whereYear('data_conclusao', now()->year)
                    ->whereMonth('data_conclusao', now()->month)
                    ->count(),
            ];
        });
    }

    /**
     * Aniversariantes do mês (com destaque para os da semana).
     *
     * @return array<int, array<string, mixed>>
     */
    public function aniversariantes(User $usuario, ?int $congregacaoId): array
    {
        return $this->comCache('aniversariantes', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): array {
            $hoje = CarbonImmutable::now();

            // A ordenação pelo dia do mês é feita em PHP: `DAY()` só existe no
            // MySQL e a lista de um mês é curta o bastante para não pesar.
            $membros = Membro::query()
                ->visiveisPara($usuario, $congregacaoId)
                ->presentes()
                ->aniversariantesDoMes((int) $hoje->month)
                ->get(['id', 'nome', 'data_nascimento'])
                ->sortBy(fn (Membro $membro): int => (int) $membro->data_nascimento->day)
                ->take(30);

            $lista = [];

            foreach ($membros as $membro) {
                $dia = (int) $membro->data_nascimento->day;

                $lista[] = [
                    'id' => $membro->id,
                    'nome' => $membro->nome,
                    'dia' => $dia,
                    'data' => $membro->data_nascimento->format('d/m'),
                    // "Desta semana" pelo dia do mês: é assim que a secretaria
                    // olha a lista impressa.
                    'nesta_semana' => abs($dia - (int) $hoje->day) <= 3,
                ];
            }

            return $lista;
        });
    }

    /**
     * Próximas programações do calendário (7 dias).
     *
     * @return array<int, array<string, mixed>>
     */
    public function proximasProgramacoes(User $usuario, ?int $congregacaoId): array
    {
        return $this->comCache('proximas-programacoes', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): array {
            $hoje = CarbonImmutable::now()->startOfDay();

            $programacoes = Programacao::query()
                ->visiveisPara($usuario, $congregacaoId)
                ->whereBetween('data_inicio', [$hoje->format('Y-m-d'), $hoje->addDays(7)->format('Y-m-d')])
                ->with('departamento:id,nome')
                ->orderBy('data_inicio')
                ->orderBy('hora_inicio')
                ->limit(10)
                ->get();

            $lista = [];

            foreach ($programacoes as $programacao) {
                $lista[] = [
                    'id' => $programacao->id,
                    'titulo' => $programacao->titulo,
                    'tipo' => $programacao->tipo->rotulo(),
                    'cor' => $programacao->corDoCalendario(),
                    'data' => $programacao->data_inicio->format('d/m'),
                    'hora' => $programacao->hora_inicio === null
                        ? null
                        : substr($programacao->hora_inicio, 0, 5),
                    'local' => $programacao->local,
                ];
            }

            return $lista;
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function proximaEscalaDaCozinha(User $usuario, ?int $congregacaoId): ?array
    {
        return $this->comCache('proxima-escala', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): ?array {
            $escala = EscalaRefeicao::query()
                ->visiveisPara($usuario, $congregacaoId)
                ->whereDate('data', '>=', now()->toDateString())
                ->with(['departamento:id,nome', 'membroResponsavel:id,nome', 'equipe.membro:id,nome'])
                ->orderBy('data')
                ->orderBy('turno')
                ->first();

            if ($escala === null) {
                return null;
            }

            return [
                'data' => $escala->data->format('d/m'),
                'turno' => $escala->rotuloDoTurno(),
                'responsavel' => $escala->departamento->nome
                    ?? $escala->membroResponsavel->nome
                    ?? 'sem responsável',
                'equipe' => $escala->equipe
                    ->map(fn ($i): ?string => $i->membro?->nome)
                    ->filter()
                    ->take(6)
                    ->values()
                    ->all(),
            ];
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function ultimosChamados(User $usuario, ?int $congregacaoId): array
    {
        return $this->comCache('ultimos-chamados', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): array {
            $chamados = ChamadoManutencao::query()
                ->visiveisPara($usuario, $congregacaoId)
                ->with('setor:id,nome')
                ->naOrdemDaFila()
                ->limit(6)
                ->get();

            $lista = [];

            foreach ($chamados as $chamado) {
                $lista[] = [
                    'id' => $chamado->id,
                    'titulo' => $chamado->titulo,
                    'setor' => $chamado->setor?->nome,
                    'prioridade' => $chamado->prioridade->rotulo(),
                    'prioridade_tom' => $chamado->prioridade->tom(),
                    'status' => $chamado->status->rotulo(),
                    'status_tom' => $chamado->status->tom(),
                ];
            }

            return $lista;
        });
    }

    /** Visitantes diferentes neste mes. Conta so: nome fica na tela do modulo. */
    public function visitantesDoMes(User $usuario, ?int $congregacaoId): int
    {
        return (int) $this->comCache('visitantes', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): int {
            $hoje = now('America/Cuiaba');

            return VisitanteVisita::query()
                ->whereBetween('data', [$hoje->copy()->startOfMonth()->toDateString(), $hoje->toDateString()])
                ->whereIn('visitante_id', Visitante::query()
                    ->when($this->alvo($usuario, $congregacaoId) !== null, fn (Builder $q) => $q->where('congregacao_id', $this->alvo($usuario, $congregacaoId)))
                    ->select('id'))
                ->distinct()
                ->count('visitante_id');
        });
    }

    /**
     * Totais da igreja, sem nenhuma contribuicao por pessoa.
     *
     * @return array<string, mixed>
     */
    public function tesouraria(User $usuario, ?int $congregacaoId): array
    {
        return $this->comCache('tesouraria', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): array {
            $alvo = $this->alvo($usuario, $congregacaoId);
            $hoje = now('America/Cuiaba');
            $livro = app(LivroCaixa::class);

            $saldo = ContaFinanceira::query()->where('ativa', true)->when($alvo !== null, fn (Builder $q) => $q->where('congregacao_id', $alvo))->get()
                ->sum(fn (ContaFinanceira $conta): float => (float) $livro->saldoDaConta($conta));

            $mes = Lancamento::query()->efetivos()->whereNull('transferencia_id')
                ->when($alvo !== null, fn (Builder $q) => $q->where('congregacao_id', $alvo))
                ->whereBetween('data_competencia', [$hoje->copy()->startOfMonth()->toDateString(), $hoje->copy()->endOfMonth()->toDateString()]);

            $contas = ContaPagar::query()
                ->whereIn('status', [ContaPagar::ABERTA, ContaPagar::APROVADA])
                ->when($alvo !== null, fn (Builder $q) => $q->where('congregacao_id', $alvo))
                ->whereBetween('vencimento', [$hoje->toDateString(), $hoje->copy()->addDays(7)->toDateString()]);

            return [
                'saldo' => number_format($saldo, 2, '.', ''),
                'resultado_mes' => number_format(Lancamento::saldoEmCentavos($mes) / 100, 2, '.', ''),
                'contas_semana' => $contas->count(),
            ];
        });
    }

    public function presentesNaEbd(User $usuario, ?int $congregacaoId): int
    {
        return (int) $this->comCache('ebd', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): int {
            $alvo = $this->alvo($usuario, $congregacaoId);
            $hoje = now('America/Cuiaba');
            $data = $hoje->isSunday() ? $hoje->toDateString() : $hoje->copy()->previous(CarbonInterface::SUNDAY)->toDateString();

            return EbdPresenca::query()->where('status', 'presente')
                ->whereIn('aula_id', EbdAula::query()->whereDate('data', $data)
                    ->when($alvo !== null, fn (Builder $a) => $a->whereHas('classe', fn (Builder $c) => $c->where('congregacao_id', $alvo)))
                    ->select('id'))
                ->count();
        });
    }

    public function pgsPendentes(User $usuario, ?int $congregacaoId): int
    {
        return (int) $this->comCache('pgs', $usuario, $congregacaoId, fn (): int => count(app(RelatoriosDePg::class)->pendentes($this->alvo($usuario, $congregacaoId))));
    }

    public function criancasPresentes(User $usuario, ?int $congregacaoId): int
    {
        return (int) $this->comCache('infantil', $usuario, $congregacaoId, function () use ($usuario, $congregacaoId): int {
            $alvo = $this->alvo($usuario, $congregacaoId);

            return InfantilCheckin::query()->whereNull('checkout_em')
                ->whereHas('sessao', fn (Builder $q) => $q->whereDate('data', now('America/Cuiaba')->toDateString())
                    ->when($alvo !== null, fn (Builder $s) => $s->where('congregacao_id', $alvo)))
                ->count();
        });
    }

    /**
     * Por usuario, e nao por congregacao: o lider ve so os bens do departamento dele.
     *
     * @return array{ativos: int, aguardando: int}
     */
    public function patrimonio(User $usuario): array
    {
        return Cache::remember("painel:patrimonio:{$usuario->id}", now()->addMinutes(self::MINUTOS_DE_CACHE), fn (): array => [
            'ativos' => Bem::query()->visiveisPara($usuario)->emUso()->count(),
            'aguardando' => $usuario->can('patrimonio.editar') ? app(CadastroDeBens::class)->aguardando($usuario)->count() : 0,
        ]);
    }

    private function alvo(User $usuario, ?int $congregacaoId): ?int
    {
        return $usuario->veTodasCongregacoes() ? $congregacaoId : $usuario->congregacao_id;
    }

    /** Limpa o cache do painel — usado quando um teste precisa do número novo. */
    public function esquecerCache(): void
    {
        Cache::flush();
    }
}
