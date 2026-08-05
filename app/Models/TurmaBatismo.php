<?php

namespace App\Models;

use App\Enums\StatusTurmaBatismo;
use Carbon\CarbonInterface;
use Database\Factories\TurmaBatismoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Turma de aulas de batismo (ex.: "Turma 2026.1").
 *
 * @property int $id
 * @property int $congregacao_id
 * @property string $nome
 * @property CarbonInterface|null $data_inicio
 * @property CarbonInterface|null $data_fim
 * @property string|null $professor
 * @property StatusTurmaBatismo $status
 * @property string|null $observacoes
 */
#[Fillable([
    'congregacao_id', 'nome', 'data_inicio', 'data_fim',
    'professor', 'status', 'observacoes',
])]
class TurmaBatismo extends Model
{
    /** @use HasFactory<TurmaBatismoFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'turmas_batismo';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StatusTurmaBatismo::class,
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
            ->useLogName('turma-batismo');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return HasMany<CandidatoBatismo, $this> */
    public function candidatos(): HasMany
    {
        return $this->hasMany(CandidatoBatismo::class)->orderBy('nome');
    }

    /** @return HasMany<AulaBatismo, $this> */
    public function aulas(): HasMany
    {
        return $this->hasMany(AulaBatismo::class)->orderBy('data');
    }

    public function estaAberta(): bool
    {
        return $this->status === StatusTurmaBatismo::Aberta;
    }
}
