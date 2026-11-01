<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed da base do IBPaz.
     *
     * A ordem importa: as permissoes precisam existir antes do administrador,
     * que recebe o papel `administrador` ao ser criado.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            CongregacaoSeeder::class,
            AdminSeeder::class,
            DepartamentoSeeder::class,
            SetorSeeder::class,
            FinanceiroSeeder::class,
        ]);
    }
}
