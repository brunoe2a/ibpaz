<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $congregacao_id
 * @property string $nome
 * @property int|null $idade_minima
 * @property int|null $idade_maxima
 * @property int|null $setor_id
 * @property int $ordem
 * @property bool $ativa
 */
#[Fillable(['congregacao_id', 'nome', 'idade_minima', 'idade_maxima', 'setor_id', 'ordem', 'ativa'])]
class EbdClasse extends Model
{
    protected $table = 'ebd_classes';

    protected $attributes = ['ativa' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativa' => 'boolean'];
    }

    /** @return HasMany<EbdMatricula, $this> */
    public function matriculas(): HasMany
    {
        return $this->hasMany(EbdMatricula::class, 'classe_id');
    }

    /** @return HasMany<EbdAula, $this> */
    public function aulas(): HasMany
    {
        return $this->hasMany(EbdAula::class, 'classe_id');
    }

    /** @return HasMany<EbdClasseProfessor, $this> */
    public function professores(): HasMany
    {
        return $this->hasMany(EbdClasseProfessor::class, 'classe_id');
    }

    /** @param Builder<self> $query */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $query->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->where('congregacao_id', $usuario->congregacao_id));
    }

    public function serveParaIdade(?int $idade): bool
    {
        return $idade !== null
            && ($this->idade_minima === null || $idade >= $this->idade_minima)
            && ($this->idade_maxima === null || $idade <= $this->idade_maxima);
    }
}
