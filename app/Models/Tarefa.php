<?php

namespace App\Models;

use App\Enums\StatusTarefa;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $congregacao_id
 * @property string $titulo
 * @property string|null $descricao
 * @property string $tipo
 * @property StatusTarefa $status
 * @property string $prioridade
 * @property CarbonInterface|null $prazo
 * @property int|null $responsavel_id
 * @property int|null $departamento_id
 * @property int|null $criado_por
 * @property CarbonInterface|null $concluida_em
 * @property string|null $origem_type
 * @property int|null $origem_id
 * @property int|null $serie_id
 */
#[Fillable([
    'congregacao_id', 'titulo', 'descricao', 'tipo', 'status', 'prioridade', 'prazo',
    'responsavel_id', 'departamento_id', 'criado_por', 'concluida_em', 'origem_type',
    'origem_id', 'serie_id',
])]
class Tarefa extends Model
{
    use LogsActivity, SoftDeletes;

    public const TIPOS = ['administrativa' => 'Administrativa', 'pastoral' => 'Pastoral', 'financeira' => 'Financeira'];

    public const PRIORIDADES = ['baixa' => 'Baixa', 'media' => 'Média', 'alta' => 'Alta'];

    protected $table = 'tarefas';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusTarefa::class, 'prazo' => 'date', 'concluida_em' => 'datetime'];
    }

    /** Titulo e descricao ficam fora: tarefa pastoral pode citar pessoa. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'prioridade', 'prazo', 'responsavel_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('tarefa');
    }

    /** @return BelongsTo<User, $this> */
    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsavel_id');
    }

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criado_por');
    }

    /** @return BelongsTo<Departamento, $this> */
    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return MorphTo<Model, $this> */
    public function origem(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<TarefaItem, $this> */
    public function itens(): HasMany
    {
        return $this->hasMany(TarefaItem::class)->orderBy('ordem')->orderBy('id');
    }

    /** @return HasMany<TarefaComentario, $this> */
    public function comentarios(): HasMany
    {
        return $this->hasMany(TarefaComentario::class);
    }

    /** @return HasMany<TarefaAnexo, $this> */
    public function anexos(): HasMany
    {
        return $this->hasMany(TarefaAnexo::class);
    }

    /** @return HasMany<TarefaMovimento, $this> */
    public function movimentos(): HasMany
    {
        return $this->hasMany(TarefaMovimento::class);
    }

    /**
     * Quem tem o modulo ve as da congregacao. Quem nao tem ve so o que e seu. Tarefa
     * pastoral nunca entra em listagem geral: so o responsavel, quem criou e o gabinete.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $proprias = fn (Builder $q) => $q->where('responsavel_id', $usuario->id)->orWhere('criado_por', $usuario->id);

        if (! $usuario->can('tarefas.visualizar')) {
            $query->where($proprias);

            return;
        }

        if (! $usuario->veTodasCongregacoes()) {
            $query->where('congregacao_id', $usuario->congregacao_id);
        }

        if (! $usuario->can('gabinete.visualizar')) {
            $query->where(fn (Builder $q) => $q->where('tipo', '!=', 'pastoral')->orWhere($proprias));
        }
    }

    /** @param Builder<self> $query */
    public function scopeAbertas(Builder $query): void
    {
        $query->whereIn('status', [StatusTarefa::AFazer, StatusTarefa::EmAndamento]);
    }

    public function atrasada(): bool
    {
        return $this->status->aberta() && $this->prazo !== null
            && $this->prazo->toDateString() < now('America/Cuiaba')->toDateString();
    }
}
