<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $congregacao_id
 * @property string $nome
 * @property int $idade_minima
 * @property int $idade_maxima
 * @property int|null $capacidade
 * @property int|null $setor_id
 * @property bool $ativa
 */
#[Fillable(['congregacao_id', 'nome', 'idade_minima', 'idade_maxima', 'capacidade', 'setor_id', 'ativa'])]
class InfantilSala extends Model
{
    protected $table = 'infantil_salas';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativa' => 'boolean'];
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return BelongsTo<Setor, $this> */
    public function setor(): BelongsTo
    {
        return $this->belongsTo(Setor::class);
    }

    /** @param Builder<self> $query */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $query->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->where('congregacao_id', $usuario->congregacao_id));
    }
}
