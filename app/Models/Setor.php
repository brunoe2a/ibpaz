<?php

namespace App\Models;

use Database\Factories\SetorFactory;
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
 * Setor físico da igreja (Templo Principal, Cozinha, Guarita...).
 *
 * @property int $id
 * @property int $congregacao_id
 * @property string $nome
 * @property bool $ativo
 */
#[Fillable(['congregacao_id', 'nome', 'ativo'])]
class Setor extends Model
{
    /** @use HasFactory<SetorFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'setores';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('setor');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return HasMany<ChamadoManutencao, $this> */
    public function chamados(): HasMany
    {
        return $this->hasMany(ChamadoManutencao::class);
    }

    /** Conta tambem o bem excluido: a plaqueta dele continua apontando para ca. */
    public function temBens(): bool
    {
        return Bem::withTrashed()->where('setor_id', $this->id)->exists();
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
