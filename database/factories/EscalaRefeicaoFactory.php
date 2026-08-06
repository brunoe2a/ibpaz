<?php

namespace Database\Factories;

use App\Enums\StatusEscala;
use App\Enums\TurnoRefeicao;
use App\Models\Congregacao;
use App\Models\EscalaRefeicao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EscalaRefeicao>
 */
class EscalaRefeicaoFactory extends Factory
{
    protected $model = EscalaRefeicao::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'congregacao_id' => Congregacao::factory(),
            // Domingo mais próximo — é o caso real da igreja.
            'data' => now()->next('Sunday'),
            'turno' => TurnoRefeicao::Manha,
            'status' => StatusEscala::Planejada,
        ];
    }

    public function noTurno(TurnoRefeicao $turno): static
    {
        return $this->state(fn (): array => ['turno' => $turno]);
    }

    public function na(string $data): static
    {
        return $this->state(fn (): array => ['data' => $data]);
    }
}
