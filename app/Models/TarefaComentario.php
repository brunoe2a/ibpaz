<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tarefa_id
 * @property int|null $autor_id
 * @property string $texto
 */
#[Fillable(['tarefa_id', 'autor_id', 'texto'])]
class TarefaComentario extends Model
{
    protected $table = 'tarefa_comentarios';

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }
}
