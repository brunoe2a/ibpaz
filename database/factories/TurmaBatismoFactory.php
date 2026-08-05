<?php

namespace Database\Factories;

use App\Enums\StatusTurmaBatismo;
use App\Models\Congregacao;
use App\Models\TurmaBatismo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TurmaBatismo>
 */
class TurmaBatismoFactory extends Factory
{
    protected $model = TurmaBatismo::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'congregacao_id' => Congregacao::factory(),
            'nome' => 'Turma '.fake()->unique()->numberBetween(2020, 2030).'.1',
            'data_inicio' => now()->subMonth(),
            'professor' => fake()->name(),
            'status' => StatusTurmaBatismo::Aberta,
        ];
    }

    public function encerrada(): static
    {
        return $this->state(fn (): array => [
            'status' => StatusTurmaBatismo::Encerrada,
            'data_fim' => now(),
        ]);
    }
}
