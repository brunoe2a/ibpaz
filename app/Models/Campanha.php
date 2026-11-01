<?php

namespace App\Models;

use App\Enums\StatusCampanha;
use App\Support\Permissoes;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int|null $congregacao_id
 * @property string $canal
 * @property int|null $whatsapp_conexao_id
 * @property string $assunto
 * @property string $corpo
 * @property array<string, mixed> $publico
 * @property StatusCampanha $status
 * @property CarbonInterface|null $agendada_para
 * @property int|null $criado_por
 * @property int|null $enviado_por
 * @property CarbonInterface|null $iniciada_em
 * @property CarbonInterface|null $concluida_em
 * @property-read int $enviados_count
 * @property-read int $falhas_count
 */
#[Fillable([
    'congregacao_id', 'canal', 'whatsapp_conexao_id', 'assunto', 'corpo', 'publico', 'status', 'agendada_para',
    'criado_por', 'enviado_por', 'iniciada_em', 'concluida_em',
])]
class Campanha extends Model
{
    use LogsActivity, SoftDeletes;

    protected $table = 'campanhas';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'publico' => 'array',
            'status' => StatusCampanha::class,
            'agendada_para' => 'datetime',
            'iniciada_em' => 'datetime',
            'concluida_em' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['assunto', 'status', 'agendada_para', 'enviado_por'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('campanha');
    }

    /** @return HasMany<CampanhaDestinatario, $this> */
    public function destinatarios(): HasMany
    {
        return $this->hasMany(CampanhaDestinatario::class);
    }

    /** @return BelongsTo<WhatsAppConexao, $this> */
    public function conexao(): BelongsTo
    {
        return $this->belongsTo(WhatsAppConexao::class, 'whatsapp_conexao_id');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criado_por');
    }

    /** @return BelongsTo<User, $this> */
    public function remetente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enviado_por');
    }

    /**
     * Lider de departamento ve as proprias. O resto segue a congregacao.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        if ($usuario->hasRole(Permissoes::PAPEL_LIDER_DEPARTAMENTO)) {
            $query->where('criado_por', $usuario->id);

            return;
        }

        if (! $usuario->veTodasCongregacoes()) {
            $query->where('congregacao_id', $usuario->congregacao_id);
        }
    }

    public function encerrarSeTerminou(): void
    {
        $restam = $this->destinatarios()->whereIn('status', ['pendente', 'enviando'])->exists();

        if (! $restam && $this->fresh()?->status === StatusCampanha::Enviando) {
            $this->update(['status' => StatusCampanha::Concluida, 'concluida_em' => now()]);
        }
    }
}
