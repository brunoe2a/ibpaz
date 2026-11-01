<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Linha unica. O que ja aconteceu antes de `data_inicio` esta no saldo inicial.
 *
 * @property int $id
 * @property CarbonInterface $data_inicio
 * @property string $alcada_aprovacao
 * @property array<int|string, array<string, int|null>>|null $contas_padrao por congregacao e forma
 * @property array<string, array<string, string>>|null $planos_por_categoria
 * @property string|null $patrimonio_alcada_baixa
 * @property int|null $patrimonio_plano_venda_id
 */
#[Fillable(['data_inicio', 'alcada_aprovacao', 'contas_padrao', 'planos_por_categoria', 'patrimonio_alcada_baixa', 'patrimonio_plano_venda_id'])]
class FinanceiroConfiguracao extends Model
{
    protected $table = 'financeiro_configuracoes';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data_inicio' => 'date', 'alcada_aprovacao' => 'decimal:2', 'contas_padrao' => 'array', 'planos_por_categoria' => 'array'];
    }

    public static function atual(): ?self
    {
        return self::query()->first();
    }
}
