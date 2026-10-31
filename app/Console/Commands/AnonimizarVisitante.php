<?php

namespace App\Console\Commands;

use App\Models\Visitante;
use App\Services\AnonimizacaoDeVisitante;
use Illuminate\Console\Command;

class AnonimizarVisitante extends Command
{
    protected $signature = 'ibpaz:anonimizar-visitante
                            {visitante : ID do visitante que pediu a exclusao}
                            {--force : Nao perguntar a confirmacao}';

    protected $description = 'Anonimiza o cadastro de um visitante a pedido do titular (LGPD)';

    public function handle(AnonimizacaoDeVisitante $anonimizacao): int
    {
        $id = (int) $this->argument('visitante');
        $visitante = Visitante::withTrashed()->find($id);

        if ($visitante === null) {
            $this->error("Visitante #{$id} nao encontrado.");

            return self::FAILURE;
        }

        if ($visitante->membro_id !== null) {
            $this->warn("O visitante #{$id} virou o membro #{$visitante->membro_id}. Use ibpaz:anonimizar-membro tambem.");
        }

        $this->warn("Isto apaga nome, contatos e anotacoes de {$visitante->nome}. Nao tem volta.");

        if (! $this->option('force') && ! $this->confirm('Confirma a anonimizacao?', false)) {
            $this->line('Cancelado.');

            return self::SUCCESS;
        }

        $anonimizacao->anonimizar($visitante);
        $this->info("Cadastro #{$id} anonimizado.");

        return self::SUCCESS;
    }
}
