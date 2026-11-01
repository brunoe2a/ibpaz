<?php

namespace App\Services\Pg;

use App\Models\PequenoGrupo;
use App\Models\PgParticipante;
use App\Models\PgReuniao;
use App\Models\PgTema;
use App\Services\ArquivoDoSistema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class RelatoriosDePg
{
    public function __construct(
        private readonly PequenosGrupos $pgs,
        private readonly ArquivoDoSistema $arquivos,
    ) {}

    /** @return list<array<string, int|string|null>> */
    public function temasDoFormulario(int $congregacaoId, int $limite): array
    {
        return array_values(PgTema::query()->where('congregacao_id', $congregacaoId)->latest('data')->limit($limite)->get()
            ->map(fn (PgTema $t): array => [
                'value' => (string) $t->id,
                'label' => $t->titulo,
                'material_url' => $this->arquivos->url($t->material_pdf),
                'material_antes_url' => $this->arquivos->url($t->material_antes),
                'material_depois_url' => $this->arquivos->url($t->material_depois),
            ])->all());
    }

    /**
     * Quem nao tinha saido do PG naquela data, mais quem ja consta como presente: sem
     * isso, corrigir um relatorio antigo apagaria a presenca de quem saiu depois. A
     * entrada nao filtra, porque o visitante e cadastrado depois da reuniao em que veio.
     *
     * @param  list<int>  $presentes
     * @return list<array{id: int, nome: string|null, batizado: bool, menor_12: bool}>
     */
    public function participantesDoFormulario(PequenoGrupo $grupo, string $data, array $presentes = []): array
    {
        $participantes = $grupo->participantes()
            ->where(fn (Builder $q) => $q
                ->whereNull('saida')
                ->orWhereDate('saida', '>', $data)
                ->orWhereIn('id', $presentes))
            ->with(['membro:id,nome,batismo_data,data_nascimento', 'visitante:id,nome,data_nascimento'])
            ->get()
            ->sortBy(fn (PgParticipante $p): string => (string) $p->pessoaNome());

        return array_values($participantes->map(fn (PgParticipante $p): array => [
            'id' => $p->id,
            'nome' => $p->pessoaNome(),
            'batizado' => $p->batizado(),
            'menor_12' => $p->menorDe12($data),
        ])->all());
    }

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
    public function consolidado(?int $congregacaoId, string $inicio, string $fim, ?int $regiaoId = null, ?int $redeId = null): array
    {
        $linhas = PgReuniao::query()
            ->whereBetween('data', [$inicio, $fim])
            ->whereHas('grupo', fn (Builder $q) => $q
                ->when($congregacaoId !== null, fn (Builder $g) => $g->where('congregacao_id', $congregacaoId))
                ->when($regiaoId !== null, fn (Builder $g) => $g->where('regiao_id', $regiaoId))
                ->when($redeId !== null, fn (Builder $g) => $g->whereHas('regiao', fn (Builder $r) => $r->where('rede_id', $redeId))))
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
