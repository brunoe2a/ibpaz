<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\DepartamentoFactory;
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
 * Departamento da IBPaz (Louvor, EBD, Diáconos, PG's...).
 *
 * @property int $id
 * @property int $congregacao_id
 * @property string $nome
 * @property string|null $descricao
 * @property bool $ativo
 * @property bool $exibir_no_site
 * @property string|null $site_rotulo
 * @property string|null $site_publico
 * @property string|null $site_lema
 * @property string|null $site_horario
 * @property string|null $site_imagem
 * @property int $site_ordem
 * @property string|null $site_descricao
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 */
#[Fillable(['congregacao_id', 'nome', 'descricao', 'ativo'])]
class Departamento extends Model
{
    /** @use HasFactory<DepartamentoFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'departamentos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        // As colunas `site_*` ficam fora do fillable: so a tela da vitrine grava.
        return ['ativo' => 'boolean', 'exibir_no_site' => 'boolean', 'site_ordem' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            // Conteudo que vai para o site publico precisa de trilha de auditoria,
            // embora as colunas fiquem fora do fillable.
            ->logOnly([
                'exibir_no_site', 'site_rotulo', 'site_publico', 'site_lema',
                'site_horario', 'site_imagem', 'site_ordem', 'site_descricao',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('departamento');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return HasMany<DepartamentoLider, $this> */
    public function lideres(): HasMany
    {
        return $this->hasMany(DepartamentoLider::class);
    }

    /** @return HasMany<DepartamentoParticipante, $this> */
    public function participantes(): HasMany
    {
        return $this->hasMany(DepartamentoParticipante::class);
    }

    /** Participantes que ainda estão no departamento (sem data de saída). */
    /** @return HasMany<DepartamentoParticipante, $this> */
    public function participantesAtivos(): HasMany
    {
        return $this->participantes()->whereNull('data_saida');
    }

    /**
     * Este usuário lidera este departamento?
     *
     * O papel `lider-departamento` só pode mexer nos próprios departamentos, e
     * o vínculo é indireto: usuário → membro (mesmo nome/e-mail não serve) →
     * liderança. Por isso a checagem é por `membro_id` nas lideranças.
     */
    public function eLideradoPeloMembro(?int $membroId): bool
    {
        if ($membroId === null) {
            return false;
        }

        return $this->lideres()->where('membro_id', $membroId)->exists();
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
