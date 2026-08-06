<?php

namespace Database\Factories;

use App\Enums\PrioridadeChamado;
use App\Enums\StatusChamado;
use App\Models\ChamadoManutencao;
use App\Models\Congregacao;
use App\Models\Setor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChamadoManutencao>
 */
class ChamadoManutencaoFactory extends Factory
{
    protected $model = ChamadoManutencao::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $congregacao = Congregacao::factory();

        return [
            'congregacao_id' => $congregacao,
            'setor_id' => Setor::factory()->state(fn (array $attributes): array => [
                'congregacao_id' => $attributes['congregacao_id'] ?? $congregacao,
            ]),
            'titulo' => 'Reparo em '.fake()->word(),
            'descricao' => fake()->sentence(),
            'prioridade' => PrioridadeChamado::Media,
            'status' => StatusChamado::Aberto,
            'data_abertura' => now()->subDays(3),
        ];
    }

    public function comPrioridade(PrioridadeChamado $prioridade): static
    {
        return $this->state(fn (): array => ['prioridade' => $prioridade]);
    }

    public function comStatus(StatusChamado $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }

    /** Chamado já fechado, com data e custo — o que o relatório soma. */
    public function concluido(float $custo = 250.00): static
    {
        return $this->state(fn (): array => [
            'status' => StatusChamado::Concluido,
            'data_conclusao' => now(),
            'custo' => $custo,
        ]);
    }
}
