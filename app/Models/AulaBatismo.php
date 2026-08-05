<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uma aula da turma de batismo.
 *
 * @property int $id
 * @property int $turma_batismo_id
 * @property CarbonInterface $data
 * @property string $tema
 */
#[Fillable(['turma_batismo_id', 'data', 'tema'])]
class AulaBatismo extends Model
{
    protected $table = 'aulas_batismo';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data' => 'date'];
    }

    /** @return BelongsTo<TurmaBatismo, $this> */
    public function turma(): BelongsTo
    {
        return $this->belongsTo(TurmaBatismo::class, 'turma_batismo_id');
    }

    /** @return HasMany<PresencaAulaBatismo, $this> */
    public function presencas(): HasMany
    {
        return $this->hasMany(PresencaAulaBatismo::class, 'aula_batismo_id');
    }
}
