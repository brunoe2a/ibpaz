<?php

namespace App\Console\Commands;

use App\Models\SiteToken;
use Illuminate\Console\Command;

/**
 * Gera o token que o site institucional usa para ler a API.
 *
 * Uso: `php artisan ibpaz:site-token "Site KingHost"`
 */
class GerarTokenDoSite extends Command
{
    protected $signature = 'ibpaz:site-token {nome : Nome para identificar quem usa o token}';

    protected $description = 'Gera um token de acesso para a API do site (o texto aparece uma única vez)';

    public function handle(): int
    {
        $nome = $this->argument('nome');

        if (! is_string($nome) || trim($nome) === '') {
            $this->error('Informe um nome para o token.');

            return self::FAILURE;
        }

        ['texto' => $texto] = SiteToken::gerar($nome);

        $this->info('Token gerado. Ele não será mostrado de novo, guarde agora:');
        $this->line($texto);

        return self::SUCCESS;
    }
}
