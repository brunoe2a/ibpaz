<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $orcamento_id
 * @property int $plano_conta_id
 * @property int|null $departamento_id
 * @property int $mes
 * @property string $valor
 */
#[Fillable(['orcamento_id', 'plano_conta_id', 'departamento_id', 'mes', 'valor'])]
class OrcamentoItem extends Model
{
    protected $table = 'orcamento_itens';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['valor' => 'decimal:2'];
    }
}
