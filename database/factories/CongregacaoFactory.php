<?php

namespace Database\Factories;

use App\Enums\TipoCongregacao;
use App\Models\Congregacao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Congregacao>
 */
class CongregacaoFactory extends Factory
{
    protected $model = Congregacao::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nome' => 'IBPaz '.fake()->unique()->city(),
            'tipo' => TipoCongregacao::Filial,
            'cidade' => fake()->city(),
            'estado' => 'MT',
            'ativa' => true,
        ];
    }

    public function sede(): static
    {
        return $this->state(fn (): array => [
            'nome' => 'IBPaz Sede',
            'tipo' => TipoCongregacao::Sede,
        ]);
    }
}
