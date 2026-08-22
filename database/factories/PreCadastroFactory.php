<?php

namespace Database\Factories;

use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Congregacao;
use App\Models\PreCadastro;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PreCadastro>
 */
class PreCadastroFactory extends Factory
{
    protected $model = PreCadastro::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'congregacao_id' => Congregacao::factory(),
            'origem' => OrigemPreCadastro::LinkPublico,
            'status' => StatusPreCadastro::Pendente,
            'nome' => fake()->name(),
            // Sem CPF por padrao: quem precisa de CPF passa um valido, e quem
            // nao precisa nao esbarra no unique de `cpf_pendente`.
            'cpf' => null,
            'data_nascimento' => fake()->dateTimeBetween('-70 years', '-12 years'),
            'celular' => fake()->numerify('65#########'),
            'email' => fake()->unique()->safeEmail(),
        ];
    }

    public function daImportacao(string $referencia): static
    {
        return $this->state(fn (): array => [
            'origem' => OrigemPreCadastro::Importacao,
            'origem_referencia' => $referencia,
        ]);
    }

    public function comStatus(StatusPreCadastro $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }
}
