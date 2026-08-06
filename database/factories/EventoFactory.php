<?php

namespace Database\Factories;

use App\Enums\StatusEvento;
use App\Models\Congregacao;
use App\Models\Evento;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Evento>
 */
class EventoFactory extends Factory
{
    protected $model = Evento::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'congregacao_id' => Congregacao::factory(),
            'nome' => 'Evento '.fake()->unique()->word(),
            'data_inicio' => now()->addWeek()->toDateString(),
            'data_fim' => now()->addWeek()->addDay()->toDateString(),
            'local' => 'Templo Principal',
            'status' => StatusEvento::InscricoesAbertas,
            'valor_inscricao' => 0,
        ];
    }

    public function pago(float $valor = 50.00): static
    {
        return $this->state(fn (): array => ['valor_inscricao' => $valor]);
    }

    public function comVagas(int $vagas): static
    {
        return $this->state(fn (): array => ['vagas' => $vagas]);
    }

    public function comStatus(StatusEvento $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }
}
