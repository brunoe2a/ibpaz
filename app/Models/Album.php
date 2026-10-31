<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Álbum da galeria de fotos. Nasce privado: o link público só existe depois que
 * alguém da equipe publica.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property int|null $evento_id
 * @property string $titulo
 * @property string $slug
 * @property string|null $descricao
 * @property CarbonInterface|null $data
 * @property bool $publico
 * @property int|null $capa_foto_id
 * @property int|null $fotos_count contagem do withCount() das listagens
 * @property int|null $fotos_min_id primeira foto, do withMin() das listagens
 */
#[Fillable(['congregacao_id', 'evento_id', 'titulo', 'descricao', 'data', 'publico', 'capa_foto_id'])]
class Album extends Model
{
    use LogsActivity;

    protected $table = 'albuns';

    protected static function booted(): void
    {
        // O sufixo evita que dois "Culto de Natal" disputem o mesmo link.
        static::creating(function (self $album): void {
            $album->slug = Str::slug($album->titulo).'-'.Str::lower(Str::random(6));
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'date',
            'publico' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('album');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return BelongsTo<Evento, $this> */
    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    /** @return HasMany<AlbumFoto, $this> */
    public function fotos(): HasMany
    {
        return $this->hasMany(AlbumFoto::class)->orderBy('id');
    }

    /** Foto escolhida como capa ou, na falta dela, a primeira do álbum. */
    public function idDaCapa(): ?int
    {
        return $this->capa_foto_id ?? $this->fotos_min_id;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePublicos(Builder $query): void
    {
        $query->where('publico', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeVisiveisPara(Builder $query, User $usuario, ?int $congregacaoId = null): void
    {
        if (! $usuario->veTodasCongregacoes()) {
            $query->where('congregacao_id', $usuario->congregacao_id);

            return;
        }

        if ($congregacaoId !== null) {
            $query->where('congregacao_id', $congregacaoId);
        }
    }
}
