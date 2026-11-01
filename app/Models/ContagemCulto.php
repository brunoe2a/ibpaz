<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $congregacao_id
 * @property int|null $programacao_id
 * @property CarbonInterface $data
 * @property int $conta_id
 * @property string $status
 * @property int|null $contado_por_1
 * @property int|null $contado_por_2
 * @property string|null $observacoes
 */
#[Fillable([
    'congregacao_id', 'programacao_id', 'data', 'conta_id', 'status', 'contado_por_1',
    'contado_por_2', 'observacoes',
])]
class ContagemCulto extends Model
{
    public const ABERTA = 'aberta';

    public const CONFERIDA = 'conferida';

    public const LANCADA = 'lancada';

    public const ROTULOS_STATUS = [self::ABERTA => 'Aberta', self::CONFERIDA => 'Conferida', self::LANCADA => 'Lançada'];

    protected $table = 'contagens_culto';

    protected $attributes = ['status' => self::ABERTA];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'date'];
    }

    /** @return HasMany<ContagemItem, $this> */
    public function itens(): HasMany
    {
        return $this->hasMany(ContagemItem::class, 'contagem_id');
    }

    /** @return BelongsTo<ContaFinanceira, $this> */
    public function conta(): BelongsTo
    {
        return $this->belongsTo(ContaFinanceira::class, 'conta_id');
    }

    /** @return BelongsTo<User, $this> */
    public function primeiroContador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contado_por_1');
    }

    /** @return BelongsTo<User, $this> */
    public function segundoContador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contado_por_2');
    }

    /** @param Builder<self> $query */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $query->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->where('congregacao_id', $usuario->congregacao_id));
    }
}
