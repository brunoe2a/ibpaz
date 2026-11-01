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
use Illuminate\Database\Eloquent\Relations\HasMany;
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
 * @property int|null $serie_id
 * @property bool $editada_manualmente
 * @property int|null $setor_id
 * @property string $visibilidade
 */
#[Fillable([
    'congregacao_id', 'titulo', 'tipo', 'data_inicio', 'data_fim',
    'hora_inicio', 'hora_fim', 'local', 'departamento_id', 'evento_id',
    'descricao', 'cor', 'serie_id', 'editada_manualmente', 'setor_id', 'visibilidade',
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
            'editada_manualmente' => 'boolean',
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

    /** @return BelongsTo<Setor, $this> */
    public function setor(): BelongsTo
    {
        return $this->belongsTo(Setor::class);
    }

    /** @return BelongsTo<ProgramacaoSerie, $this> */
    public function serie(): BelongsTo
    {
        return $this->belongsTo(ProgramacaoSerie::class);
    }

    /** @return HasMany<ProgramacaoResponsavel, $this> */
    public function responsaveis(): HasMany
    {
        return $this->hasMany(ProgramacaoResponsavel::class);
    }

    /** Compromisso interno, como horario de gabinete, nao mostra titulo a terceiros. */
    public function tituloPara(?User $usuario): string
    {
        return $this->visibilidade === 'interna' && ! $usuario?->can('gabinete.visualizar')
            ? 'Reservado'
            : $this->titulo;
    }

    /** Outra programacao no mesmo setor, dia e horario. O nome e so para o aviso. */
    public function conflitoDeSetor(): ?self
    {
        if ($this->setor_id === null) {
            return null;
        }

        return self::query()
            ->whereKeyNot($this->id)
            ->where('setor_id', $this->setor_id)
            ->whereDate('data_inicio', $this->data_inicio->toDateString())
            ->when($this->hora_inicio !== null && $this->hora_fim !== null, fn (Builder $horario) => $horario
                ->where(fn (Builder $q) => $q->whereNull('hora_inicio')->orWhereNull('hora_fim')
                    ->orWhere(fn (Builder $cruza) => $cruza
                        ->where('hora_inicio', '<', $this->hora_fim)
                        ->where('hora_fim', '>', $this->hora_inicio))))
            ->first();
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
