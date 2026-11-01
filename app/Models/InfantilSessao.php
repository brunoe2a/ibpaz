<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $congregacao_id
 * @property CarbonInterface $data
 * @property int|null $programacao_id
 * @property string $status
 */
#[Fillable(['congregacao_id', 'data', 'programacao_id', 'status'])]
class InfantilSessao extends Model
{
    protected $table = 'infantil_sessoes';

    protected $attributes = ['status' => 'aberta'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'date'];
    }

    /** @return HasMany<InfantilCheckin, $this> */
    public function checkins(): HasMany
    {
        return $this->hasMany(InfantilCheckin::class, 'sessao_id');
    }

    /** @param Builder<self> $query */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $query->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->where('congregacao_id', $usuario->congregacao_id));
    }
}
