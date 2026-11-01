<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $congregacao_id
 * @property string $nome
 * @property int|null $coordenador_membro_id
 */
#[Fillable(['congregacao_id', 'nome', 'coordenador_membro_id'])]
class PgRede extends Model
{
    protected $table = 'pg_redes';

    /** @return HasMany<PgRegiao, $this> */
    public function regioes(): HasMany
    {
        return $this->hasMany(PgRegiao::class, 'rede_id');
    }

    /** @return BelongsTo<Membro, $this> */
    public function coordenador(): BelongsTo
    {
        return $this->belongsTo(Membro::class, 'coordenador_membro_id');
    }
}
