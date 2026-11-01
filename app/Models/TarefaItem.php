<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tarefa_id
 * @property string $descricao
 * @property bool $feito
 * @property int $ordem
 */
#[Fillable(['tarefa_id', 'descricao', 'feito', 'ordem'])]
class TarefaItem extends Model
{
    protected $table = 'tarefa_itens';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['feito' => 'boolean'];
    }
}
