<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Caixa, banco ou carteira digital. O saldo nunca mora aqui: ver `LivroCaixa`.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property string $nome
 * @property string $tipo
 * @property string|null $banco
 * @property string|null $agencia
 * @property string|null $numero
 * @property string|null $codigo_contabil
 * @property string $saldo_inicial
 * @property CarbonInterface $data_saldo_inicial
 * @property bool $ativa
 */
#[Fillable([
    'congregacao_id', 'nome', 'tipo', 'banco', 'agencia', 'numero', 'codigo_contabil', 'saldo_inicial',
    'data_saldo_inicial', 'ativa',
])]
class ContaFinanceira extends Model
{
    use LogsActivity;

    public const TIPOS = ['caixa' => 'Caixa', 'banco' => 'Banco', 'digital' => 'Digital'];

    protected $table = 'contas_financeiras';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['saldo_inicial' => 'decimal:2', 'data_saldo_inicial' => 'date', 'ativa' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges()->useLogName('conta-financeira');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return HasMany<Lancamento, $this> */
    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class, 'conta_id');
    }

    /** @param Builder<self> $query */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $query->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->where('congregacao_id', $usuario->congregacao_id));
    }
}
