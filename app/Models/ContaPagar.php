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
 * @property int $id
 * @property int $congregacao_id
 * @property int|null $fornecedor_id
 * @property string $descricao
 * @property int $plano_conta_id
 * @property int|null $fundo_id
 * @property int|null $departamento_id
 * @property string $valor
 * @property CarbonInterface $vencimento
 * @property CarbonInterface $competencia
 * @property string $status
 * @property int|null $aprovado_por
 * @property CarbonInterface|null $aprovado_em
 * @property CarbonInterface|null $pago_em
 * @property int|null $conta_id
 * @property int|null $lancamento_id
 * @property int $parcela
 * @property int $total_parcelas
 * @property string|null $grupo_id
 * @property string|null $serie_id
 * @property string|null $origem_type
 * @property int|null $origem_id
 * @property string|null $motivo_cancelamento
 * @property int|null $criado_por
 */
#[Fillable([
    'congregacao_id', 'fornecedor_id', 'descricao', 'plano_conta_id', 'fundo_id', 'departamento_id',
    'valor', 'vencimento', 'competencia', 'status', 'aprovado_por', 'aprovado_em', 'pago_em',
    'conta_id', 'lancamento_id', 'parcela', 'total_parcelas', 'grupo_id', 'serie_id', 'origem_type',
    'origem_id', 'motivo_cancelamento', 'criado_por',
])]
class ContaPagar extends Model
{
    use LogsActivity;

    public const ABERTA = 'aberta';

    public const APROVADA = 'aprovada';

    public const PAGA = 'paga';

    public const CANCELADA = 'cancelada';

    public const ROTULOS_STATUS = [self::ABERTA => 'Aberta', self::APROVADA => 'Aprovada', self::PAGA => 'Paga', self::CANCELADA => 'Cancelada'];

    protected $table = 'contas_pagar';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'valor' => 'decimal:2', 'vencimento' => 'date', 'competencia' => 'date',
            'aprovado_em' => 'datetime', 'pago_em' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['valor', 'vencimento', 'status', 'aprovado_por', 'motivo_cancelamento'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('conta-pagar');
    }

    /** @return BelongsTo<Fornecedor, $this> */
    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    /** @return BelongsTo<PlanoConta, $this> */
    public function plano(): BelongsTo
    {
        return $this->belongsTo(PlanoConta::class, 'plano_conta_id');
    }

    /** @return HasMany<ContaPagarAnexo, $this> */
    public function anexos(): HasMany
    {
        return $this->hasMany(ContaPagarAnexo::class);
    }

    /** @param Builder<self> $query */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $query->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->where('congregacao_id', $usuario->congregacao_id));
    }

    /** @param Builder<self> $query */
    public function scopeEmAberto(Builder $query): void
    {
        $query->whereIn('status', [self::ABERTA, self::APROVADA]);
    }
}
