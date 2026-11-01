<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $rede_id
 * @property string $nome
 * @property int|null $supervisor_membro_id
 * @property bool $ativa
 */
#[Fillable(['rede_id', 'nome', 'supervisor_membro_id', 'ativa'])]
class PgRegiao extends Model
{
    protected $table = 'pg_regioes';

    protected $attributes = ['ativa' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativa' => 'boolean'];
    }

    /** @return BelongsTo<PgRede, $this> */
    public function rede(): BelongsTo
    {
        return $this->belongsTo(PgRede::class, 'rede_id');
    }

    /** @return BelongsTo<Membro, $this> */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(Membro::class, 'supervisor_membro_id');
    }

    /** @return HasMany<PequenoGrupo, $this> */
    public function grupos(): HasMany
    {
        return $this->hasMany(PequenoGrupo::class, 'regiao_id');
    }
}
