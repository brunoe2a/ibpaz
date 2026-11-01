<?php

namespace App\Http\Controllers\Infantil;

use App\Exports\TabelaExport;
use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\Crianca;
use App\Models\InfantilCheckin;
use App\Models\InfantilSala;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/** Numeros e nomes. Dado de saude e contato nao saem daqui, em formato nenhum. */
class RelatorioInfantilController extends Controller
{
    public const RELATORIOS = ['presenca', 'ausentes', 'lotacao'];

    public function gerar(Request $request, string $relatorio): Response
    {
        $usuario = $request->user();
        $congregacao = $usuario->veTodasCongregacoes()
            ? ($request->filled('congregacao_id') ? $request->integer('congregacao_id') : null)
            : $usuario->congregacao_id;
        $hoje = now('America/Cuiaba');
        $inicio = (string) $request->query('de', $hoje->copy()->startOfMonth()->toDateString());
        $fim = (string) $request->query('ate', $hoje->toDateString());
        $semanas = max(1, $request->integer('semanas') ?: 4);

        $tabela = match ($relatorio) {
            'presenca' => $this->presenca($congregacao, $inicio, $fim),
            'lotacao' => $this->lotacao($congregacao, $inicio, $fim),
            default => $this->ausentes($congregacao, $semanas),
        };

        if ($request->query('formato') === 'excel') {
            return Excel::download(new TabelaExport($tabela['colunas'], $tabela['linhas']), "infantil-{$relatorio}.xlsx");
        }

        return Pdf::loadView('pdf.relatorio', [
            ...$tabela,
            'totais' => null,
            'congregacaoNome' => $congregacao === null ? 'IBPaz' : Congregacao::query()->whereKey($congregacao)->value('nome'),
            'avisoLgpd' => true,
        ])->setPaper('a4')->download("infantil-{$relatorio}.pdf");
    }

    /** @return array<string, mixed> */
    private function presenca(?int $congregacao, string $inicio, string $fim): array
    {
        $grupos = $this->checkins($congregacao, $inicio, $fim)->groupBy('sala_id');
        $salas = InfantilSala::query()->pluck('nome', 'id');

        $linhas = array_values($grupos->map(fn ($grupo, $id): array => [
            (string) ($salas[$id] ?? ''),
            (string) $grupo->count(),
            (string) $grupo->pluck('crianca_id')->unique()->count(),
        ])->all());

        return ['titulo' => 'Presença por sala', 'subtitulo' => "{$inicio} a {$fim}", 'colunas' => ['Sala', 'Check-ins', 'Crianças'], 'linhas' => $linhas];
    }

    /** @return array<string, mixed> */
    private function lotacao(?int $congregacao, string $inicio, string $fim): array
    {
        $salas = InfantilSala::query()->get()->keyBy('id');

        $linhas = array_values($this->checkins($congregacao, $inicio, $fim)->groupBy('sala_id')->map(function ($grupo, $id) use ($salas): array {
            $pico = $grupo->groupBy('sessao_id')->map->count()->max();
            $capacidade = $salas[$id]->capacidade ?? null;

            return [(string) ($salas[$id]->nome ?? ''), (string) $pico, $capacidade === null ? 'Sem limite' : (string) $capacidade];
        })->all());

        return ['titulo' => 'Lotação das salas', 'subtitulo' => "{$inicio} a {$fim}", 'colunas' => ['Sala', 'Maior presença', 'Capacidade'], 'linhas' => $linhas];
    }

    /** @return array<string, mixed> */
    private function ausentes(?int $congregacao, int $semanas): array
    {
        $corte = now('America/Cuiaba')->subWeeks($semanas)->toDateString();

        $criancas = Crianca::query()
            ->when($congregacao !== null, fn ($q) => $q->where('congregacao_id', $congregacao))
            ->whereDoesntHave('checkins', fn ($q) => $q->whereHas('sessao', fn ($s) => $s->whereDate('data', '>=', $corte)))
            ->orderBy('nome')
            ->get(['id', 'nome']);

        return [
            'titulo' => 'Crianças ausentes',
            'subtitulo' => "Sem check-in há {$semanas} semanas",
            'colunas' => ['Criança'],
            'linhas' => array_values($criancas->map(fn (Crianca $c): array => [$c->nome])->all()),
        ];
    }

    /** @return Collection<int, InfantilCheckin> */
    private function checkins(?int $congregacao, string $inicio, string $fim): Collection
    {
        return InfantilCheckin::query()
            ->whereHas('sessao', fn ($q) => $q
                ->whereBetween('data', [$inicio, $fim])
                ->when($congregacao !== null, fn ($s) => $s->where('congregacao_id', $congregacao)))
            ->get(['id', 'sessao_id', 'crianca_id', 'sala_id']);
    }
}
