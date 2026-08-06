<?php

namespace Database\Seeders;

use App\Models\Congregacao;
use App\Models\Setor;
use Illuminate\Database\Seeder;

/**
 * Os 14 setores físicos da sede da IBPaz.
 *
 * Idempotente: procura pelo nome dentro da sede antes de criar.
 */
class SetorSeeder extends Seeder
{
    /** @var list<string> */
    private const SETORES = [
        'Templo Principal',
        'Recepção Principal',
        'Corredor Principal',
        'Salão Maria Kleim',
        'Salas Corredor Principal',
        'Secretaria e Gabinetes',
        'Sala Parte Superior',
        'Departamento Infantil — Bloco 1 e Bloco 2',
        'Espaço Gourmet',
        'Studio',
        'Cozinha e Almoxarifado',
        'Quadra e Estacionamento',
        'Guarita',
        'Apartamento',
    ];

    public function run(): void
    {
        $sede = Congregacao::sede();

        if ($sede === null) {
            $this->command->warn('Sede não encontrada — rode o CongregacaoSeeder antes.');

            return;
        }

        foreach (self::SETORES as $nome) {
            Setor::firstOrCreate(
                ['congregacao_id' => $sede->id, 'nome' => $nome],
                ['ativo' => true],
            );
        }

        $this->command->info(count(self::SETORES).' setores prontos na sede.');
    }
}
