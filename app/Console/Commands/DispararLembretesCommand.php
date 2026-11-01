<?php

namespace App\Console\Commands;

use App\Enums\StatusCampanha;
use App\Jobs\ProcessarCampanha;
use App\Models\Campanha;
use App\Services\DispararLembretes;
use Illuminate\Console\Command;

/** Roda a cada 15 minutos: lembretes devidos e campanhas agendadas que chegaram na hora. */
class DispararLembretesCommand extends Command
{
    protected $signature = 'ibpaz:disparar-lembretes';

    protected $description = 'Entrega lembretes devidos e inicia campanhas agendadas';

    public function handle(DispararLembretes $lembretes): int
    {
        Campanha::query()
            ->where('status', StatusCampanha::Agendada)
            ->where('agendada_para', '<=', now())
            ->pluck('id')
            ->each(fn (int $id) => ProcessarCampanha::dispatch($id));

        $this->info($lembretes->executar().' lembrete(s) entregue(s).');

        return self::SUCCESS;
    }
}
