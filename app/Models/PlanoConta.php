<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Plano da igreja toda, sem congregacao: o consolidado precisa somar a mesma coisa.
 *
 * @property int $id
 * @property string $codigo
 * @property string $nome
 * @property string $tipo
 * @property int|null $pai_id
 * @property bool $aceita_lancamento
 * @property bool $automatica
 * @property bool $imobilizado
 * @property string|null $codigo_contabil
 * @property bool $ativa
 */
#[Fillable([
    'codigo', 'nome', 'tipo', 'pai_id', 'aceita_lancamento', 'automatica', 'imobilizado',
    'codigo_contabil', 'ativa',
])]
class PlanoConta extends Model
{
    protected $table = 'plano_contas';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['aceita_lancamento' => 'boolean', 'automatica' => 'boolean', 'imobilizado' => 'boolean', 'ativa' => 'boolean'];
    }

    /** @return HasMany<Lancamento, $this> */
    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class, 'plano_conta_id');
    }

    /** @return HasMany<self, $this> */
    public function filhas(): HasMany
    {
        return $this->hasMany(self::class, 'pai_id');
    }
}
