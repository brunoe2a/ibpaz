<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $classe_id
 * @property int $periodo_id
 * @property CarbonInterface $data
 * @property int|null $licao_numero
 * @property string|null $tema
 * @property int|null $professor_id
 * @property int $visitantes_qtd
 * @property int $biblias_qtd
 * @property int $revistas_qtd
 * @property string $oferta
 * @property string|null $observacoes
 * @property int|null $registrada_por
 * @property int|null $contagem_id
 */
#[Fillable([
    'classe_id', 'periodo_id', 'data', 'licao_numero', 'tema', 'professor_id', 'visitantes_qtd',
    'biblias_qtd', 'revistas_qtd', 'oferta', 'observacoes', 'registrada_por', 'contagem_id',
])]
class EbdAula extends Model
{
    protected $table = 'ebd_aulas';

    protected $attributes = ['oferta' => '0.00', 'visitantes_qtd' => 0, 'biblias_qtd' => 0, 'revistas_qtd' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'date', 'oferta' => 'decimal:2'];
    }

    /** @return HasMany<EbdPresenca, $this> */
    public function presencas(): HasMany
    {
        return $this->hasMany(EbdPresenca::class, 'aula_id');
    }

    /** @return BelongsTo<EbdClasse, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(EbdClasse::class, 'classe_id');
    }
}
