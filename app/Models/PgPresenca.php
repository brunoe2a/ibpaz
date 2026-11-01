<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $reuniao_id
 * @property int $participante_id
 */
#[Fillable(['reuniao_id', 'participante_id'])]
class PgPresenca extends Model
{
    protected $table = 'pg_presencas';

    /** @return BelongsTo<PgParticipante, $this> */
    public function participante(): BelongsTo
    {
        return $this->belongsTo(PgParticipante::class, 'participante_id');
    }
}
