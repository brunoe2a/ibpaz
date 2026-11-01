<?php

namespace App\Console\Commands;

use App\Models\ProgramacaoSerie;
use App\Services\GerarOcorrencias;
use Illuminate\Console\Command;

class EstenderAgenda extends Command
{
    protected $signature = 'ibpaz:estender-agenda';

    protected $description = 'Mantem 12 meses de ocorrencias das series da agenda';

    public function handle(GerarOcorrencias $ocorrencias): int
    {
        $criadas = ProgramacaoSerie::query()->where('ativa', true)->get()
            ->sum(fn (ProgramacaoSerie $serie): int => $ocorrencias->gerar($serie));

        $this->info("{$criadas} ocorrencia(s) criada(s).");

        return self::SUCCESS;
    }
}
