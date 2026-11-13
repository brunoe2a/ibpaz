<?php

namespace App\Services;

use App\Models\Programacao;
use App\Models\ProgramacaoSerie;
use Carbon\CarbonImmutable;

/**
 * Mantem 12 meses de ocorrencias a frente.
 *
 * So acrescenta o que falta: nunca toca em linha existente, entao edicao manual fica
 * intacta. Olha tambem as removidas, para o culto cancelado de um domingo nao voltar.
 */
class GerarOcorrencias
{
    private const MESES_A_FRENTE = 12;

    public function gerar(ProgramacaoSerie $serie): int
    {
        if (! $serie->ativa) {
            return 0;
        }

        $inicio = CarbonImmutable::parse($serie->inicio->format('Y-m-d'));
        $horizonte = now('America/Cuiaba')->addMonths(self::MESES_A_FRENTE)->toImmutable()->startOfDay();
        $limite = $serie->fim !== null ? $horizonte->min(CarbonImmutable::parse($serie->fim->format('Y-m-d'))) : $horizonte;

        $existentes = $serie->ocorrencias()->withTrashed()->pluck('data_inicio')
            ->map(fn ($data): string => $data->format('Y-m-d'))
            ->flip();

        $criadas = 0;

        foreach ($this->datas($serie, $inicio, $limite) as $data) {
            if ($existentes->has($data)) {
                continue;
            }

            Programacao::create([
                'congregacao_id' => $serie->congregacao_id,
                'titulo' => $serie->titulo,
                'tipo' => $serie->tipo,
                'data_inicio' => $data,
                'hora_inicio' => $serie->hora_inicio,
                'hora_fim' => $serie->hora_fim,
                'local' => $serie->local,
                'departamento_id' => $serie->departamento_id,
                'setor_id' => $serie->setor_id,
                // Sem isto a data nova nasce publica (padrao da coluna) e uma serie
                // interna volta ao site quando o horizonte avanca.
                'visibilidade' => $serie->visibilidade,
                'serie_id' => $serie->id,
            ]);
            $criadas++;
        }

        return $criadas;
    }

    /** @return iterable<string> */
    private function datas(ProgramacaoSerie $serie, CarbonImmutable $inicio, CarbonImmutable $limite): iterable
    {
        if ($serie->frequencia === 'mensal') {
            yield from $this->mensais($serie, $inicio, $limite);

            return;
        }

        $passo = $serie->frequencia === 'quinzenal' ? 14 : 7;
        $data = $inicio->dayOfWeek === $serie->dia_semana ? $inicio : $inicio->next($serie->dia_semana);

        while ($data->lte($limite)) {
            yield $data->format('Y-m-d');
            $data = $data->addDays($passo);
        }
    }

    /**
     * N-esimo dia da semana do mes. Mes sem a 5a semana fica sem ocorrencia, sem pular
     * para outro dia: "quinto domingo" nao vira quarto.
     *
     * @return iterable<string>
     */
    private function mensais(ProgramacaoSerie $serie, CarbonImmutable $inicio, CarbonImmutable $limite): iterable
    {
        $mes = $inicio->startOfMonth();
        $semana = $serie->semana_do_mes ?? 1;

        while ($mes->lte($limite)) {
            $primeira = $mes->dayOfWeek === $serie->dia_semana ? $mes : $mes->next($serie->dia_semana);
            $data = $primeira->addWeeks($semana - 1);

            if ($data->month === $mes->month && $data->gte($inicio) && $data->lte($limite)) {
                yield $data->format('Y-m-d');
            }

            $mes = $mes->addMonth();
        }
    }
}
