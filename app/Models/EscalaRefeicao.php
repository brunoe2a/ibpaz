<?php

namespace App\Models;

use App\Enums\StatusEscala;
use App\Enums\TurnoRefeicao;
use Carbon\CarbonInterface;
use Database\Factories\EscalaRefeicaoFactory;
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
 * Escala de refeição de um turno.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property CarbonInterface $data
 * @property TurnoRefeicao $turno
 * @property int|null $departamento_id
 * @property int|null $membro_responsavel_id
 * @property string|null $cardapio
 * @property string|null $observacoes
 * @property StatusEscala $status
 */
#[Fillable([
    'congregacao_id', 'data', 'turno', 'departamento_id',
    'membro_responsavel_id', 'cardapio', 'observacoes', 'status',
])]
class EscalaRefeicao extends Model
{
    /** @use HasFactory<EscalaRefeicaoFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'escalas_refeicao';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'date',
            'turno' => TurnoRefeicao::class,
            'status' => StatusEscala::class,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('escala-refeicao');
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

    /** @return BelongsTo<Membro, $this> */
    public function membroResponsavel(): BelongsTo
    {
        return $this->belongsTo(Membro::class, 'membro_responsavel_id');
    }

    /** @return HasMany<EscalaRefeicaoEquipe, $this> */
    public function equipe(): HasMany
    {
        return $this->hasMany(EscalaRefeicaoEquipe::class, 'escala_refeicao_id');
    }

    /** A escala tem alguém responsável (departamento ou membro)? */
    public function temResponsavel(): bool
    {
        return $this->departamento_id !== null || $this->membro_responsavel_id !== null;
    }

    /** Rótulo do turno, já sabendo se a data cai num domingo. */
    public function rotuloDoTurno(): string
    {
        return $this->data->isSunday()
            ? $this->turno->rotuloDeDomingo()
            : $this->data->translatedFormat('l').' '.$this->turno->rotulo();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeDoMes(Builder $query, int $ano, int $mes): void
    {
        $query->whereYear('data', $ano)->whereMonth('data', $mes);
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
