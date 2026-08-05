<?php

namespace Database\Seeders;

use App\Enums\TipoCongregacao;
use App\Models\Congregacao;
use Illuminate\Database\Seeder;

/**
 * Cria a sede da IBPaz.
 *
 * Idempotente: se ja houver uma sede, nada acontece. Roda no entrypoint junto
 * com as permissoes — o sistema nao funciona sem uma congregacao padrao.
 */
class CongregacaoSeeder extends Seeder
{
    public function run(): void
    {
        if (Congregacao::sede() !== null) {
            return;
        }

        Congregacao::create([
            'nome' => 'IBPaz Sede',
            'tipo' => TipoCongregacao::Sede,
            'ativa' => true,
        ]);
    }
}
