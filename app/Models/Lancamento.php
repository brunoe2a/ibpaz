<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Uma linha do livro-caixa. `valor` e sempre positivo; quem da o sinal e `tipo`.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property int $conta_id
 * @property int|null $plano_conta_id
 * @property int|null $fundo_id
 * @property int|null $departamento_id
 * @property string $tipo
 * @property string $valor
 * @property CarbonInterface $data_competencia
 * @property CarbonInterface|null $data_pagamento
 * @property string $status
 * @property string|null $forma
 * @property string $descricao
 * @property string|null $documento
 * @property string|null $origem_type
 * @property int|null $origem_id
 * @property int|null $estorno_de_id
 * @property string|null $transferencia_id
 * @property int|null $registrado_por
 */
#[Fillable([
    'congregacao_id', 'conta_id', 'plano_conta_id', 'fundo_id', 'departamento_id', 'tipo',
    'valor', 'data_competencia', 'data_pagamento', 'status', 'forma', 'descricao', 'documento',
    'origem_type', 'origem_id', 'estorno_de_id', 'transferencia_id', 'registrado_por',
])]
class Lancamento extends Model
{
    use LogsActivity, SoftDeletes;

    public const PREVISTO = 'previsto';

    public const REALIZADO = 'realizado';

    public const ESTORNADO = 'estornado';

    public const ROTULOS_STATUS = [self::PREVISTO => 'Previsto', self::REALIZADO => 'Realizado', self::ESTORNADO => 'Estornado'];

    protected $table = 'lancamentos';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['valor' => 'decimal:2', 'data_competencia' => 'date', 'data_pagamento' => 'date'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['conta_id', 'plano_conta_id', 'fundo_id', 'tipo', 'valor', 'data_competencia', 'status'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('lancamento');
    }

    /** @return BelongsTo<ContaFinanceira, $this> */
    public function conta(): BelongsTo
    {
        return $this->belongsTo(ContaFinanceira::class, 'conta_id');
    }

    /** @return BelongsTo<PlanoConta, $this> */
    public function plano(): BelongsTo
    {
        return $this->belongsTo(PlanoConta::class, 'plano_conta_id');
    }

    /** @return BelongsTo<Fundo, $this> */
    public function fundo(): BelongsTo
    {
        return $this->belongsTo(Fundo::class);
    }

    /** @return BelongsTo<Departamento, $this> */
    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    /** @param Builder<self> $query */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $query->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->where('lancamentos.congregacao_id', $usuario->congregacao_id));
    }

    /**
     * O que movimentou dinheiro. O estornado entra junto com o contrario dele: os dois
     * aconteceram, e somar os dois e o que mantem o saldo de um mes fechado de pe.
     *
     * @param  Builder<self>  $query
     */
    public function scopeEfetivos(Builder $query): void
    {
        $query->whereIn('lancamentos.status', [self::REALIZADO, self::ESTORNADO]);
    }

    /**
     * Soma em centavos. Decimal somado como float erra no terceiro lancamento de 0,10.
     *
     * @param  Builder<self>  $query
     */
    public static function saldoEmCentavos(Builder $query): int
    {
        return (int) (clone $query)
            ->reorder()
            ->selectRaw("COALESCE(SUM(CASE WHEN lancamentos.tipo = 'entrada' THEN ROUND(lancamentos.valor * 100) ELSE -ROUND(lancamentos.valor * 100) END), 0) AS centavos")
            ->value('centavos');
    }

    public function veioDeEvento(): bool
    {
        return $this->origem_type === (new EventoMovimento)->getMorphClass();
    }
}
