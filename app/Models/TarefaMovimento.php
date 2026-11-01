<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tarefa_id
 * @property string|null $status_anterior
 * @property string $status_novo
 * @property int|null $autor_id
 */
#[Fillable(['tarefa_id', 'status_anterior', 'status_novo', 'autor_id'])]
class TarefaMovimento extends Model
{
    protected $table = 'tarefa_movimentos';

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }
}
