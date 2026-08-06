<?php

namespace App\Models;

use App\Enums\TipoProgramacao;
use Carbon\CarbonInterface;
use Database\Factories\ProgramacaoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Uma entrada do calendário anual.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property string $titulo
 * @property TipoProgramacao $tipo
 * @property CarbonInterface $data_inicio
 * @property CarbonInterface|null $data_fim
 * @property string|null $hora_inicio
 * @property string|null $hora_fim
 * @property string|null $local
 * @property int|null $departamento_id
 * @property int|null $evento_id
 * @property string|null $descricao
 * @property string|null $cor
 */
#[Fillable([
    'congregacao_id', 'titulo', 'tipo', 'data_inicio', 'data_fim',
    'hora_inicio', 'hora_fim', 'local', 'departamento_id', 'evento_id',
    'descricao', 'cor',
])]
class Programacao extends Model
{
    /** @use HasFactory<ProgramacaoFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'programacoes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoProgramacao::class,
            'data_inicio' => 'date',
            'data_fim' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('programacao');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return BelongsTo<Departamento, $this> */
    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    /** @return BelongsTo<Evento, $this> */
    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    /** Cor a usar no calendário: a da programação ou a padrão do tipo. */
    public function corDoCalendario(): string
    {
        return $this->cor ?? $this->tipo->cor();
    }

    /**
     * Programações que tocam o período.
     *
     * "Tocar" e não "começar dentro": um evento de 28/12 a 03/01 pertence aos
     * dois meses, e sumir de um deles seria perder informação na tela.
     *
     * @param  Builder<self>  $query
     */
    public function scopeNoPeriodo(Builder $query, string $de, string $ate): void
    {
        $query->where(function (Builder $q) use ($de, $ate): void {
            $q->whereBetween('data_inicio', [$de, $ate])
                ->orWhereBetween('data_fim', [$de, $ate])
                ->orWhere(function (Builder $dentro) use ($de, $ate): void {
                    $dentro->where('data_inicio', '<=', $de)
                        ->where('data_fim', '>=', $ate);
                });
        });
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
