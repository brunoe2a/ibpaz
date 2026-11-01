<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tarefa_id
 * @property string $caminho
 * @property string $nome_original
 * @property int|null $enviado_por
 */
#[Fillable(['tarefa_id', 'caminho', 'nome_original', 'enviado_por'])]
class TarefaAnexo extends Model
{
    protected $table = 'tarefa_anexos';
}
