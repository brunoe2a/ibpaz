<?php

namespace Database\Factories;

use App\Models\Congregacao;
use App\Models\Setor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Setor>
 */
class SetorFactory extends Factory
{
    protected $model = Setor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'congregacao_id' => Congregacao::factory(),
            'nome' => 'Setor '.fake()->unique()->word(),
            'ativo' => true,
        ];
    }
}
