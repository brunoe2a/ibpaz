<?php

namespace App\Models;

use App\Enums\OrigemVinculoFoto;
use App\Enums\StatusVinculoFoto;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma pessoa marcada numa foto.
 *
 * @property int $id
 * @property int $album_foto_id
 * @property int $membro_id
 * @property OrigemVinculoFoto $origem
 * @property StatusVinculoFoto $status
 * @property string|null $distancia
 * @property array{x: float, y: float, largura: float, altura: float}|null $caixa
 * @property int|null $revisado_por
 * @property CarbonInterface|null $revisado_em
 */
#[Fillable(['album_foto_id', 'membro_id', 'origem', 'status', 'distancia', 'caixa', 'revisado_por', 'revisado_em'])]
class AlbumFotoMembro extends Model
{
    protected $table = 'album_foto_membros';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'origem' => OrigemVinculoFoto::class,
            'status' => StatusVinculoFoto::class,
            'caixa' => 'array',
            'revisado_em' => 'datetime',
        ];
    }

    /** @return BelongsTo<AlbumFoto, $this> */
    public function foto(): BelongsTo
    {
        return $this->belongsTo(AlbumFoto::class, 'album_foto_id');
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }
}
