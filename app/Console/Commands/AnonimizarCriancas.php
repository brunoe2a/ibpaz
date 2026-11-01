<?php

namespace App\Console\Commands;

use App\Models\Crianca;
use App\Services\Infantil\CadastroDeCriancas;
use Illuminate\Console\Command;

class AnonimizarCriancas extends Command
{
    protected $signature = 'ibpaz:anonimizar-criancas';

    protected $description = 'Anonimiza o cadastro infantil de quem chegou a idade limite';

    public function handle(CadastroDeCriancas $cadastro): int
    {
        $limite = now('America/Cuiaba')->subYears((int) config('ibpaz.infantil.idade_limite', 18))->toDateString();

        Crianca::query()
            ->whereNotNull('data_nascimento')
            ->whereDate('data_nascimento', '<=', $limite)
            ->each(fn (Crianca $crianca) => $cadastro->anonimizar($crianca));

        return self::SUCCESS;
    }
}
