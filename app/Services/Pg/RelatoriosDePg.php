<?php

namespace App\Services\Pg;

use App\Models\PequenoGrupo;
use App\Models\PgParticipante;
use App\Models\PgReuniao;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class RelatoriosDePg
{
    public function __construct(private readonly PequenosGrupos $pgs) {}

    /** @return array<string, int|float> */
    public function painel(?int $congregacaoId): array
    {
        $ano = now('America/Cuiaba')->format('Y');
        $grupos = PequenoGrupo::query()->when($congregacaoId !== null, fn (Builder $q) => $q->where('congregacao_id', $congregacaoId));
        $ativos = (clone $grupos)->emAtividade()->pluck('id');
        $reunioes = PgReuniao::query()->whereIn('pequeno_grupo_id', $ativos)->where('realizada', true);

        return [
            'pgs_ativos' => $ativos->count(),
            'participantes' => (int) PgParticipante::query()->whereIn('pequeno_grupo_id', $ativos)->whereNull('saida')->count(),
            'media_por_reuniao' => round((float) (clone $reunioes)->avg('total'), 1),
            'nao_crentes' => (int) (clone $reunioes)->whereYear('data', (int) $ano)->selectRaw('COALESCE(SUM(nao_crentes_maiores_12 + nao_crentes_menores_12), 0) AS t')->value('t'),
            'multiplicacoes' => (clone $grupos)->whereYear('multiplicado_em', (int) $ano)->count(),
            'pendentes' => count($this->pendentes($congregacaoId)),
        ];
    }

    /** @return list<array{id: int, nome: string, data: string}> */
    public function pendentes(?int $congregacaoId, ?int $regiaoId = null): array
    {
        $lista = [];

        $grupos = PequenoGrupo::query()->emAtividade()->whereNotNull('dia_semana')
            ->when($congregacaoId !== null, fn (Builder $q) => $q->where('congregacao_id', $congregacaoId))
            ->when($regiaoId !== null, fn (Builder $q) => $q->where('regiao_id', $regiaoId))
            ->get();

        foreach ($grupos as $grupo) {
            $data = $this->pgs->ultimaData($grupo);

            if ($data !== null && ! PgReuniao::query()->where('pequeno_grupo_id', $grupo->id)->whereDate('data', $data)->exists()) {
                $lista[] = ['id' => $grupo->id, 'nome' => $grupo->nome, 'data' => $data];
            }
        }

        return $lista;
    }

    /**
     * Soma de todos os PGs por data, como o consolidado do legado, agora aberta por regiao.
     *
     * @return list<array<string, mixed>>
     */
    public function consolidado(?int $congregacaoId, string $inicio, string $fim, ?int $regiaoId = null): array
    {
        $linhas = PgReuniao::query()
            ->whereBetween('data', [$inicio, $fim])
            ->whereHas('grupo', fn (Builder $q) => $q
                ->when($congregacaoId !== null, fn (Builder $g) => $g->where('congregacao_id', $congregacaoId))
                ->when($regiaoId !== null, fn (Builder $g) => $g->where('regiao_id', $regiaoId)))
            ->with('grupo.regiao.rede')
            ->get()
            ->groupBy(fn (PgReuniao $r): string => $r->data->toDateString().'|'.($r->grupo?->regiao->nome ?? 'Sem região'))
            ->sortKeys()
            ->map(function (Collection $grupo, string $chave): array {
                [$data, $regiao] = explode('|', $chave, 2);

                return [
                    'data' => $data,
                    'regiao' => $regiao,
                    'rede' => $grupo->first()?->grupo?->regiao?->rede?->nome,
                    'realizadas' => $grupo->where('realizada', true)->count(),
                    'nao_realizadas' => $grupo->where('realizada', false)->count(),
                    'crentes_maiores_12' => $grupo->sum('crentes_maiores_12'),
                    'crentes_menores_12' => $grupo->sum('crentes_menores_12'),
                    'nao_crentes_maiores_12' => $grupo->sum('nao_crentes_maiores_12'),
                    'nao_crentes_menores_12' => $grupo->sum('nao_crentes_menores_12'),
                    'total' => $grupo->sum('total'),
                ];
            });

        return array_values($linhas->all());
    }
}
