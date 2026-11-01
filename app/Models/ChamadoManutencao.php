<?php

namespace App\Models;

use App\Enums\PrioridadeChamado;
use App\Enums\StatusChamado;
use Carbon\CarbonInterface;
use Database\Factories\ChamadoManutencaoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Chamado de manutenção do patrimônio.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property int $setor_id
 * @property int|null $bem_id
 * @property string $titulo
 * @property string|null $descricao
 * @property PrioridadeChamado $prioridade
 * @property StatusChamado $status
 * @property int|null $aberto_por
 * @property int|null $responsavel_id
 * @property CarbonInterface $data_abertura
 * @property CarbonInterface|null $data_prevista
 * @property CarbonInterface|null $data_conclusao
 * @property string|null $custo
 * @property string|null $observacoes_conclusao
 */
#[Fillable([
    'congregacao_id', 'setor_id', 'bem_id', 'titulo', 'descricao', 'prioridade', 'status',
    'aberto_por', 'responsavel_id', 'data_abertura', 'data_prevista',
    'data_conclusao', 'custo', 'observacoes_conclusao',
])]
class ChamadoManutencao extends Model
{
    /** @use HasFactory<ChamadoManutencaoFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'chamados_manutencao';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prioridade' => PrioridadeChamado::class,
            'status' => StatusChamado::class,
            'data_abertura' => 'date',
            'data_prevista' => 'date',
            'data_conclusao' => 'date',
            'custo' => 'decimal:2',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('chamado-manutencao');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return BelongsTo<Bem, $this> */
    public function bem(): BelongsTo
    {
        return $this->belongsTo(Bem::class)->withTrashed();
    }

    /** @return BelongsTo<Setor, $this> */
    public function setor(): BelongsTo
    {
        return $this->belongsTo(Setor::class);
    }

    /** @return BelongsTo<User, $this> */
    public function abertoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aberto_por');
    }

    /** @return BelongsTo<User, $this> */
    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsavel_id');
    }

    /** @return HasMany<ChamadoAnexo, $this> */
    public function anexos(): HasMany
    {
        return $this->hasMany(ChamadoAnexo::class, 'chamado_manutencao_id');
    }

    /** @return HasMany<ChamadoMovimento, $this> */
    public function movimentos(): HasMany
    {
        return $this->hasMany(ChamadoMovimento::class, 'chamado_manutencao_id')->oldest();
    }

    /**
     * Chamados ainda na fila da manutenção.
     *
     * @param  Builder<self>  $query
     */
    public function scopeEmAberto(Builder $query): void
    {
        $query->whereIn('status', [StatusChamado::Aberto->value, StatusChamado::EmAndamento->value]);
    }

    /**
     * Ordena pela urgência real: prioridade primeiro, depois o mais antigo.
     *
     * `CASE WHEN` e não `FIELD()`: o `FIELD` é exclusivo do MySQL e explode em
     * qualquer outro driver (a suíte roda em SQLite). Ordenação é lógica de
     * negócio — não deve depender do banco de plantão.
     *
     * @param  Builder<self>  $query
     */
    public function scopeNaOrdemDaFila(Builder $query): void
    {
        $query
            ->orderByRaw(
                "CASE prioridade
                    WHEN 'urgente' THEN 1
                    WHEN 'alta' THEN 2
                    WHEN 'media' THEN 3
                    ELSE 4
                END"
            )
            ->orderBy('data_abertura');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeVisiveisPara(Builder $query, User $usuario, ?int $congregacaoId = null): void
    {
        if (! $usuario->veTodasCongregacoes()) {
            $query->where('congregacao_id', $usuario->congregacao_id);

            return;
        }

        if ($congregacaoId !== null) {
            $query->where('congregacao_id', $congregacaoId);
        }
    }
}
