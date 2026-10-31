<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $album_id
 * @property string $caminho
 * @property string $caminho_miniatura
 * @property int $largura
 * @property int $altura
 * @property int $bytes
 * @property CarbonInterface|null $analisada_em
 * @property int|null $enviada_por
 * @property CarbonInterface|null $created_at
 */
#[Fillable(['album_id', 'caminho', 'caminho_miniatura', 'largura', 'altura', 'bytes', 'analisada_em', 'enviada_por'])]
class AlbumFoto extends Model
{
    protected $table = 'album_fotos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'analisada_em' => 'datetime',
        ];
    }

    /** @return BelongsTo<Album, $this> */
    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }

    /** @return HasMany<AlbumFotoMembro, $this> */
    public function vinculos(): HasMany
    {
        return $this->hasMany(AlbumFotoMembro::class);
    }
}
