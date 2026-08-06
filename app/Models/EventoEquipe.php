<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Equipe de uma área do evento (decoração, som, recepção, cantina, cozinha).
 *
 * @property int $id
 * @property int $evento_id
 * @property string $area
 * @property string|null $observacoes
 */
#[Fillable(['evento_id', 'area', 'observacoes'])]
class EventoEquipe extends Model
{
    protected $table = 'evento_equipes';

    /** @return BelongsTo<Evento, $this> */
    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    /** @return BelongsToMany<Membro, $this> */
    public function membros(): BelongsToMany
    {
        return $this->belongsToMany(Membro::class, 'evento_equipe_membros')
            ->withTimestamps();
    }
}
