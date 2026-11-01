<?php

namespace App\Console\Commands;

use App\Models\PgReuniao;
use Illuminate\Console\Command;

/** Observacao cita pessoas e nao da para limpar por nome. Passados 5 anos, sai; os numeros ficam. */
class LimparObservacoesDePg extends Command
{
    private const ANOS = 5;

    protected $signature = 'ibpaz:limpar-observacoes-de-pg';

    protected $description = 'Apaga observacoes de presenca e pedidos de oracao com mais de 5 anos';

    public function handle(): int
    {
        PgReuniao::query()
            ->whereDate('data', '<', now('America/Cuiaba')->subYears(self::ANOS)->toDateString())
            ->where(fn ($q) => $q->whereNotNull('obs_presenca')->orWhereNotNull('pedidos_oracao'))
            ->update(['obs_presenca' => null, 'pedidos_oracao' => null]);

        return self::SUCCESS;
    }
}
