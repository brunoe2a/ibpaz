<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $frequencia
 */
#[Fillable(['frequencia'])]
class TarefaSerie extends Model
{
    protected $table = 'tarefa_series';
}
