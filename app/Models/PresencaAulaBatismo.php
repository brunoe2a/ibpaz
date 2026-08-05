<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Presença de um candidato numa aula. Uma linha por aula × candidato.
 *
 * @property int $id
 * @property int $aula_batismo_id
 * @property int $candidato_batismo_id
 * @property bool $presente
 */
#[Fillable(['aula_batismo_id', 'candidato_batismo_id', 'presente'])]
class PresencaAulaBatismo extends Model
{
    protected $table = 'presencas_aula_batismo';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['presente' => 'boolean'];
    }

    /** @return BelongsTo<AulaBatismo, $this> */
    public function aula(): BelongsTo
    {
        return $this->belongsTo(AulaBatismo::class, 'aula_batismo_id');
    }

    /** @return BelongsTo<CandidatoBatismo, $this> */
    public function candidato(): BelongsTo
    {
        return $this->belongsTo(CandidatoBatismo::class, 'candidato_batismo_id');
    }
}
