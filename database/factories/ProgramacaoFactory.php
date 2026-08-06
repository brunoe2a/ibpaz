<?php

namespace Database\Factories;

use App\Enums\TipoProgramacao;
use App\Models\Congregacao;
use App\Models\Programacao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Programacao>
 */
class ProgramacaoFactory extends Factory
{
    protected $model = Programacao::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'congregacao_id' => Congregacao::factory(),
            'titulo' => 'Culto de '.fake()->word(),
            'tipo' => TipoProgramacao::Culto,
            'data_inicio' => now()->toDateString(),
            'hora_inicio' => '19:00',
        ];
    }

    public function em(string $data): static
    {
        return $this->state(fn (): array => ['data_inicio' => $data]);
    }

    public function doTipo(TipoProgramacao $tipo): static
    {
        return $this->state(fn (): array => ['tipo' => $tipo]);
    }
}
