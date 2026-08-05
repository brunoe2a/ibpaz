<?php

namespace Database\Factories;

use App\Enums\EstadoCivil;
use App\Enums\FormaEntrada;
use App\Enums\Sexo;
use App\Enums\StatusMembro;
use App\Models\Congregacao;
use App\Models\Membro;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Membro>
 */
class MembroFactory extends Factory
{
    protected $model = Membro::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'congregacao_id' => Congregacao::factory(),
            'nome' => fake()->name(),
            'sexo' => fake()->randomElement(Sexo::cases()),
            'estado_civil' => fake()->randomElement(EstadoCivil::cases()),
            'status' => StatusMembro::Ativo,
            'forma_entrada' => FormaEntrada::CadastroInicial,
            'data_nascimento' => fake()->dateTimeBetween('-70 years', '-12 years'),
            'celular' => fake()->numerify('65#########'),
            'email' => fake()->unique()->safeEmail(),
        ];
    }

    public function batizado(): static
    {
        return $this->state(fn (): array => [
            'forma_entrada' => FormaEntrada::Batismo,
            'batismo_data' => fake()->dateTimeBetween('-3 years', 'now'),
            'batismo_igreja' => 'Igreja Batista da Paz',
        ]);
    }

    public function comStatus(StatusMembro $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }
}
