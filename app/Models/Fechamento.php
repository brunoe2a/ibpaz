<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Mes reaberto continua nesta linha, com `fechado_em` vazio: o rastro fica.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property CarbonInterface $competencia
 * @property array<string, string>|null $saldo_final
 * @property int|null $fechado_por
 * @property CarbonInterface|null $fechado_em
 * @property int|null $reaberto_por
 * @property CarbonInterface|null $reaberto_em
 * @property string|null $motivo_reabertura
 */
#[Fillable([
    'congregacao_id', 'competencia', 'saldo_final', 'fechado_por', 'fechado_em', 'reaberto_por',
    'reaberto_em', 'motivo_reabertura',
])]
class Fechamento extends Model
{
    use LogsActivity;

    protected $table = 'fechamentos';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'competencia' => 'date',
            'saldo_final' => 'array',
            'fechado_em' => 'datetime',
            'reaberto_em' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['competencia', 'fechado_em', 'reaberto_em', 'motivo_reabertura'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('fechamento');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @param Builder<self> $query */
    public function scopeFechados(Builder $query): void
    {
        $query->whereNotNull('fechado_em');
    }
}
