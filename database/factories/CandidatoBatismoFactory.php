<?php

namespace Database\Factories;

use App\Enums\EstadoCivil;
use App\Enums\Sexo;
use App\Enums\StatusCandidato;
use App\Models\CandidatoBatismo;
use App\Models\Congregacao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CandidatoBatismo>
 */
class CandidatoBatismoFactory extends Factory
{
    protected $model = CandidatoBatismo::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'congregacao_id' => Congregacao::factory(),
            'nome' => fake()->name(),
            'sexo' => fake()->randomElement(Sexo::cases()),
            'estado_civil' => EstadoCivil::Solteiro,
            'status' => StatusCandidato::Inscrito,
            'deseja_ser_membro' => true,
            'celular' => fake()->numerify('65#########'),
            'data_nascimento' => fake()->dateTimeBetween('-60 years', '-14 years'),
            'ocupacao_principal' => fake()->jobTitle(),
            'talentos' => 'Canto e violão.',
        ];
    }

    public function semDesejoDeSerMembro(): static
    {
        return $this->state(fn (): array => ['deseja_ser_membro' => false]);
    }

    public function casado(): static
    {
        return $this->state(fn (): array => [
            'estado_civil' => EstadoCivil::Casado,
            'conjuge_nome' => fake()->name(),
            'data_casamento' => fake()->dateTimeBetween('-20 years', '-1 year'),
        ]);
    }
}
