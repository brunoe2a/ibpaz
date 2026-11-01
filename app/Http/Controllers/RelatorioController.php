<?php

namespace App\Http\Controllers;

use App\Enums\FormaEntrada;
use App\Enums\StatusCandidato;
use App\Enums\StatusMembro;
use App\Enums\TipoMovimentoEvento;
use App\Exports\MembrosExport;
use App\Models\CandidatoBatismo;
use App\Models\ChamadoManutencao;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\DepartamentoParticipante;
use App\Models\Evento;
use App\Models\Membro;
use App\Models\TransferenciaSaida;
use App\Models\TurmaBatismo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Central de relatorios.
 *
 * Todos os relatorios em tabela saem pelo mesmo blade (`pdf.relatorio`) —
 * titulo, colunas e linhas mudam, o layout nao. Os relatorios que ja tem forma
 * propria (escala da cozinha, programacao anual, financeiro de evento) sao
 * atalhos para as rotas que ja existem.
 */
class RelatorioController extends Controller
{
    public function index(Request $request): Response
    {
        // O conselho fiscal chega aqui so pelos relatorios financeiros.
        abort_unless($request->user()->canAny(['relatorios.visualizar', 'financeiro.visualizar']), 403);

        return inertia('Relatorios/Index', [
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'opcoes' => [
                'status_membro' => StatusMembro::paraSelect(),
                'formas_entrada' => FormaEntrada::paraSelect(),
            ],
            'ano_atual' => (int) now()->year,
        ]);
    }

    // ------------------------------------------------------------- Membros

    /** Listagem completa filtrada — em Excel, reusando o export da Etapa 04. */
    public function membrosExcel(Request $request): BinaryFileResponse
    {
        $this->garantir($request);

        $consulta = Membro::query()
            ->visiveisPara($request->user(), $this->congregacao($request))
            ->when(
                $request->query('status'),
                fn (Builder $q, mixed $status) => $q->where('status', $status),
            )
            ->when(
                $request->query('forma_entrada'),
                fn (Builder $q, mixed $forma) => $q->where('forma_entrada', $forma),
            )
            ->with('congregacao:id,nome');

        return Excel::download(new MembrosExport($consulta), 'relatorio-membros.xlsx');
    }

    public function aniversariantes(Request $request): HttpResponse
    {
        $this->garantir($request);

        $mes = (int) $request->query('mes', (string) now()->month);
        $mes = $mes >= 1 && $mes <= 12 ? $mes : (int) now()->month;

        $membros = Membro::query()
            ->visiveisPara($request->user(), $this->congregacao($request))
            ->presentes()
            ->aniversariantesDoMes($mes)
            ->get()
            // `DAY()` é função do MySQL — ordenar em PHP mantém o relatório
            // gerando igual em qualquer banco.
            ->sortBy(fn (Membro $membro): int => (int) $membro->data_nascimento?->day);

        $linhas = [];

        foreach ($membros as $membro) {
            $linhas[] = [
                $membro->data_nascimento?->format('d/m'),
                $membro->nome,
                $membro->idade() === null ? null : $membro->idade().' anos',
                $membro->celular,
            ];
        }

        return $this->pdf(
            titulo: 'Aniversariantes do mês',
            subtitulo: ucfirst(now()->setMonth($mes)->translatedFormat('F')),
            colunas: ['Dia', 'Nome', 'Idade', 'Celular'],
            linhas: $linhas,
            avisoLgpd: true,
            arquivo: 'aniversariantes',
        );
    }

    public function membrosPorDepartamento(Request $request): HttpResponse
    {
        $this->garantir($request);

        $participacoes = DepartamentoParticipante::query()
            ->ativos()
            // O escopo do departamento vem do próprio model, via subconsulta:
            // tipar a closure do `whereHas` como Builder genérico esconderia o
            // scope de `Departamento` do analisador.
            ->whereIn(
                'departamento_id',
                Departamento::query()
                    ->visiveisPara($request->user(), $this->congregacao($request))
                    ->select('id'),
            )
            ->with(['departamento:id,nome', 'membro:id,nome,celular'])
            ->get()
            ->sortBy([
                fn ($a, $b): int => strcmp(
                    (string) $a->departamento?->nome,
                    (string) $b->departamento?->nome,
                ),
            ]);

        $linhas = [];

        foreach ($participacoes as $participacao) {
            $linhas[] = [
                $participacao->departamento?->nome,
                $participacao->membro?->nome,
                $participacao->funcao,
                $participacao->data_entrada->format('d/m/Y'),
            ];
        }

        return $this->pdf(
            titulo: 'Membros por departamento',
            subtitulo: 'Somente participações ativas',
            colunas: ['Departamento', 'Membro', 'Função', 'Desde'],
            linhas: $linhas,
            arquivo: 'membros-por-departamento',
        );
    }

    /**
     * Membros sem departamento — a lista de quem pode ser convidado.
     */
    public function membrosSemDepartamento(Request $request): HttpResponse
    {
        $this->garantir($request);

        $membros = Membro::query()
            ->visiveisPara($request->user(), $this->congregacao($request))
            ->where('status', StatusMembro::Ativo)
            ->whereNotIn('id', DepartamentoParticipante::query()->ativos()->select('membro_id'))
            ->orderBy('nome')
            ->get();

        $linhas = [];

        foreach ($membros as $membro) {
            $linhas[] = [
                $membro->nome,
                $membro->celular,
                $membro->talentos === null ? null : mb_substr($membro->talentos, 0, 60),
            ];
        }

        return $this->pdf(
            titulo: 'Membros sem departamento',
            subtitulo: 'Oportunidade de convite',
            colunas: ['Nome', 'Celular', 'Dons e talentos'],
            linhas: $linhas,
            avisoLgpd: true,
            arquivo: 'membros-sem-departamento',
        );
    }

    /** Entradas (batismo/transferência) e saídas por período. */
    public function entradasESaidas(Request $request): HttpResponse
    {
        $this->garantir($request);

        [$de, $ate] = $this->periodo($request);

        $entradas = Membro::query()
            ->visiveisPara($request->user(), $this->congregacao($request))
            ->whereBetween('data_recebimento', [$de, $ate])
            ->orderBy('data_recebimento')
            ->get();

        $saidas = TransferenciaSaida::query()
            ->deMembrosVisiveisPara($request->user())
            ->whereBetween('data', [$de, $ate])
            ->with('membro:id,nome')
            ->orderBy('data')
            ->get();

        $linhas = [];

        foreach ($entradas as $membro) {
            $linhas[] = [
                $membro->data_recebimento?->format('d/m/Y'),
                'Entrada',
                $membro->nome,
                $membro->forma_entrada->rotulo(),
            ];
        }

        foreach ($saidas as $saida) {
            $linhas[] = [
                $saida->data->format('d/m/Y'),
                'Saída',
                $saida->membro?->nome,
                'Transferência para '.$saida->igreja_destino,
            ];
        }

        return $this->pdf(
            titulo: 'Entradas e saídas de membros',
            subtitulo: $this->rotuloDoPeriodo($de, $ate),
            colunas: ['Data', 'Tipo', 'Membro', 'Detalhe'],
            linhas: $linhas,
            totais: [
                'Total',
                count($linhas).' registro(s)',
                $entradas->count().' entrada(s)',
                $saidas->count().' saída(s)',
            ],
            arquivo: 'entradas-e-saidas',
        );
    }

    // ------------------------------------------------------------- Batismo

    public function turmasDeBatismo(Request $request): HttpResponse
    {
        $this->garantir($request);

        $turmas = TurmaBatismo::query()
            ->when(
                ! $request->user()->veTodasCongregacoes(),
                fn (Builder $q) => $q->where('congregacao_id', $request->user()->congregacao_id),
            )
            ->withCount(['candidatos', 'aulas'])
            ->orderByDesc('data_inicio')
            ->get();

        $linhas = [];

        foreach ($turmas as $turma) {
            $batizados = $turma->candidatos()
                ->where('status', StatusCandidato::Batizado)
                ->count();

            $linhas[] = [
                $turma->nome,
                $turma->professor,
                $turma->data_inicio?->format('d/m/Y'),
                (string) $turma->candidatos_count,
                (string) $turma->aulas_count,
                (string) $batizados,
                $turma->status->rotulo(),
            ];
        }

        return $this->pdf(
            titulo: 'Turmas de batismo',
            subtitulo: 'Candidatos, aulas e batizados por turma',
            colunas: ['Turma', 'Professor', 'Início', 'Candidatos', 'Aulas', 'Batizados', 'Situação'],
            linhas: $linhas,
            arquivo: 'turmas-de-batismo',
        );
    }

    public function batizadosPorPeriodo(Request $request): HttpResponse
    {
        $this->garantir($request);

        [$de, $ate] = $this->periodo($request);

        $candidatos = CandidatoBatismo::query()
            ->visiveisPara($request->user(), $this->congregacao($request))
            ->where('status', StatusCandidato::Batizado)
            ->whereBetween('batismo_data', [$de, $ate])
            ->with('turma:id,nome')
            ->orderBy('batismo_data')
            ->get();

        $linhas = [];

        foreach ($candidatos as $candidato) {
            $linhas[] = [
                $candidato->batismo_data?->format('d/m/Y'),
                $candidato->nome,
                $candidato->batismo_local,
                $candidato->turma?->nome,
                $candidato->membro_id === null ? 'Não' : 'Sim',
                $candidato->percentualPresenca() === null
                    ? null
                    : $candidato->percentualPresenca().'%',
            ];
        }

        return $this->pdf(
            titulo: 'Batizados no período',
            subtitulo: $this->rotuloDoPeriodo($de, $ate),
            colunas: ['Data', 'Nome', 'Local', 'Turma', 'Virou membro', 'Presença'],
            linhas: $linhas,
            arquivo: 'batizados',
        );
    }

    // ---------------------------------------------------------- Manutenção

    public function chamadosPorSetor(Request $request): HttpResponse
    {
        $this->garantir($request);

        [$de, $ate] = $this->periodo($request);

        $chamados = ChamadoManutencao::query()
            ->visiveisPara($request->user(), $this->congregacao($request))
            ->whereBetween('data_abertura', [$de, $ate])
            ->with('setor:id,nome')
            ->naOrdemDaFila()
            ->get();

        $linhas = [];
        $custoTotal = 0.0;

        foreach ($chamados as $chamado) {
            $custoTotal += (float) ($chamado->custo ?? 0);

            $linhas[] = [
                $chamado->setor?->nome,
                $chamado->titulo,
                $chamado->prioridade->rotulo(),
                $chamado->status->rotulo(),
                $chamado->data_abertura->format('d/m/Y'),
                $chamado->custo === null ? null : $this->moeda((float) $chamado->custo),
            ];
        }

        return $this->pdf(
            titulo: 'Chamados de manutenção',
            subtitulo: $this->rotuloDoPeriodo($de, $ate),
            colunas: ['Setor', 'Chamado', 'Prioridade', 'Situação', 'Abertura', 'Custo'],
            linhas: $linhas,
            totais: ['Total', count($linhas).' chamado(s)', '', '', '', $this->moeda($custoTotal)],
            arquivo: 'chamados-manutencao',
        );
    }

    // ------------------------------------------------------------- Eventos

    public function consolidadoDeEventos(Request $request): HttpResponse
    {
        $this->garantir($request);

        $ano = (int) $request->query('ano', (string) now()->year);

        $eventos = Evento::query()
            ->visiveisPara($request->user(), $this->congregacao($request))
            ->whereYear('data_inicio', $ano)
            ->withCount('inscricoes')
            ->withSum(
                ['movimentos as entradas' => fn (Builder $q) => $q->where('tipo', TipoMovimentoEvento::Entrada->value)],
                'valor',
            )
            ->withSum(
                ['movimentos as saidas' => fn (Builder $q) => $q->where('tipo', TipoMovimentoEvento::Saida->value)],
                'valor',
            )
            ->orderBy('data_inicio')
            ->get();

        $linhas = [];
        $totalEntradas = 0.0;
        $totalSaidas = 0.0;

        foreach ($eventos as $evento) {
            $entradas = (float) $evento->entradas;
            $saidas = (float) $evento->saidas;
            $totalEntradas += $entradas;
            $totalSaidas += $saidas;

            $linhas[] = [
                $evento->data_inicio->format('d/m/Y'),
                $evento->nome,
                (string) $evento->inscricoes_count,
                $this->moeda($entradas),
                $this->moeda($saidas),
                $this->moeda($entradas - $saidas),
            ];
        }

        return $this->pdf(
            titulo: 'Consolidado financeiro dos eventos',
            subtitulo: "Ano de {$ano}",
            colunas: ['Início', 'Evento', 'Inscritos', 'Entradas', 'Saídas', 'Saldo'],
            linhas: $linhas,
            totais: [
                'Total',
                count($linhas).' evento(s)',
                '',
                $this->moeda($totalEntradas),
                $this->moeda($totalSaidas),
                $this->moeda($totalEntradas - $totalSaidas),
            ],
            arquivo: 'consolidado-eventos',
        );
    }

    // ------------------------------------------------------------- Internos

    /**
     * @param  array<int, array<int, string|null>>  $linhas
     * @param  list<string>  $colunas
     * @param  list<string>|null  $totais
     */
    private function pdf(
        string $titulo,
        string $subtitulo,
        array $colunas,
        array $linhas,
        string $arquivo,
        ?array $totais = null,
        bool $avisoLgpd = false,
    ): HttpResponse {
        return Pdf::loadView('pdf.relatorio', [
            'titulo' => $titulo,
            'subtitulo' => $subtitulo,
            'colunas' => $colunas,
            'linhas' => $linhas,
            'totais' => $totais,
            'congregacaoNome' => Congregacao::sede()->nome ?? 'IBPaz',
            'avisoLgpd' => $avisoLgpd,
        ])
            ->setPaper('a4', count($colunas) > 5 ? 'landscape' : 'portrait')
            ->download($arquivo.'-'.now()->format('Y-m-d').'.pdf');
    }

    private function garantir(Request $request): void
    {
        abort_unless($request->user()->can('relatorios.visualizar'), 403);
    }

    private function congregacao(Request $request): ?int
    {
        $valor = (string) $request->query('congregacao_id', '');

        return $valor === '' ? null : (int) $valor;
    }

    /**
     * Período do filtro, com o ano corrente como padrão.
     *
     * @return array{0: string, 1: string}
     */
    private function periodo(Request $request): array
    {
        $de = (string) $request->query('de', '');
        $ate = (string) $request->query('ate', '');

        return [
            $de !== '' ? $de : now()->startOfYear()->toDateString(),
            $ate !== '' ? $ate : now()->endOfYear()->toDateString(),
        ];
    }

    private function rotuloDoPeriodo(string $de, string $ate): string
    {
        return 'De '.Carbon::parse($de)->format('d/m/Y')
            .' a '.Carbon::parse($ate)->format('d/m/Y');
    }

    private function moeda(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }
}
