<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Credencial da API de leitura que o site institucional consome.
 *
 * @property int $id
 * @property string $nome
 * @property string $token_hash
 * @property CarbonInterface|null $ultimo_uso_em
 * @property CarbonInterface|null $revogado_em
 * @property int|null $criado_por
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable(['nome', 'token_hash', 'criado_por'])]
class SiteToken extends Model
{
    use LogsActivity;

    protected $table = 'site_tokens';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ultimo_uso_em' => 'datetime',
            'revogado_em' => 'datetime',
        ];
    }

    /**
     * O log registra quem criou/revogou e quando, e nunca o hash: ele e o
     * segredo guardado, entao nao pode ir parar numa tabela de auditoria que
     * mais gente le.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nome', 'revogado_em'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('site');
    }

    /**
     * Cria o token e devolve o texto em claro, a unica vez em que ele existe.
     *
     * @return array{token: SiteToken, texto: string}
     */
    public static function gerar(string $nome, ?User $autor = null): array
    {
        $texto = Str::random(48);

        $token = self::query()->create([
            'nome' => $nome,
            'token_hash' => hash('sha256', $texto),
            'criado_por' => $autor?->id,
        ]);

        return ['token' => $token, 'texto' => $texto];
    }

    public function revogar(): void
    {
        $this->forceFill(['revogado_em' => now()])->save();
    }

    /** @param Builder<self> $query */
    public function scopeAtivos(Builder $query): void
    {
        $query->whereNull('revogado_em');
    }

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criado_por');
    }
}
