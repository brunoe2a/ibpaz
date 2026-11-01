<?php

namespace App\Models;

use App\Models\Concerns\TemPessoa;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $contagem_id
 * @property int $tipo_id
 * @property string $forma
 * @property string $valor
 * @property int|null $membro_id
 * @property int|null $visitante_id
 */
#[Fillable(['contagem_id', 'tipo_id', 'forma', 'valor', 'membro_id', 'visitante_id'])]
class ContagemItem extends Model
{
    use TemPessoa;

    protected $table = 'contagem_itens';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['valor' => 'decimal:2'];
    }
}
