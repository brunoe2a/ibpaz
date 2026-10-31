<?php

namespace App\Console\Commands;

use App\Enums\SituacaoVisitante;
use App\Models\Visitante;
use App\Services\AnonimizacaoDeVisitante;
use Illuminate\Console\Command;

/**
 * Retencao da LGPD: quem nao voltou nao fica no cadastro para sempre. Olha tambem os
 * apagados pela tela, que continuam com os dados ate aqui.
 */
class AnonimizarVisitantesVencidos extends Command
{
    protected $signature = 'ibpaz:anonimizar-visitantes';

    protected $description = 'Anonimiza visitantes sem retorno alem do prazo de retencao';

    public function handle(AnonimizacaoDeVisitante $anonimizacao): int
    {
        $limite = now('America/Cuiaba')
            ->subMonths((int) config('ibpaz.visitantes.retencao_meses'))
            ->toDateString();

        $vencidos = Visitante::withTrashed()
            ->where('situacao', SituacaoVisitante::SemRetorno)
            ->whereNull('anonimizado_em')
            ->where('ultima_visita_em', '<', $limite)
            ->get();

        foreach ($vencidos as $visitante) {
            $anonimizacao->anonimizar($visitante);
        }

        $this->info($vencidos->count().' visitante(s) anonimizado(s).');

        return self::SUCCESS;
    }
}
