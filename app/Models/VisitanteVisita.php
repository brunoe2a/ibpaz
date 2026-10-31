<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $visitante_id
 * @property CarbonInterface $data
 * @property string|null $ocasiao
 * @property int|null $programacao_id
 * @property int|null $registrado_por
 */
#[Fillable(['visitante_id', 'data', 'ocasiao', 'programacao_id', 'registrado_por'])]
class VisitanteVisita extends Model
{
    protected $table = 'visitante_visitas';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
