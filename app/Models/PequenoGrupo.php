<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $congregacao_id
 * @property int|null $regiao_id
 * @property string $nome
 * @property int|null $anfitriao_membro_id
 * @property string|null $endereco
 * @property string|null $bairro
 * @property string|null $cidade
 * @property string|null $lat
 * @property string|null $lng
 * @property int|null $dia_semana 0 = domingo
 * @property string|null $horario
 * @property string $publico
 * @property string $status
 * @property CarbonInterface $inicio_em
 * @property CarbonInterface|null $encerrado_em
 * @property int|null $origem_pg_id
 * @property CarbonInterface|null $multiplicado_em
 */
#[Fillable([
    'congregacao_id', 'regiao_id', 'nome', 'anfitriao_membro_id', 'endereco', 'bairro', 'cidade',
    'lat', 'lng', 'dia_semana', 'horario', 'publico', 'status', 'inicio_em', 'encerrado_em',
    'origem_pg_id', 'multiplicado_em',
])]
class PequenoGrupo extends Model
{
    use SoftDeletes;

    public const PUBLICOS = ['geral' => 'Geral', 'jovens' => 'Jovens', 'casais' => 'Casais', 'mulheres' => 'Mulheres', 'homens' => 'Homens'];

    public const STATUS = ['ativo' => 'Ativo', 'multiplicado' => 'Multiplicado', 'encerrado' => 'Encerrado'];

    protected $table = 'pequenos_grupos';

    protected $attributes = ['status' => 'ativo', 'publico' => 'geral'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['inicio_em' => 'date', 'encerrado_em' => 'date', 'multiplicado_em' => 'date'];
    }

    /** @return BelongsTo<PgRegiao, $this> */
    public function regiao(): BelongsTo
    {
        return $this->belongsTo(PgRegiao::class, 'regiao_id');
    }

    /** @return BelongsTo<Membro, $this> */
    public function anfitriao(): BelongsTo
    {
        return $this->belongsTo(Membro::class, 'anfitriao_membro_id');
    }

    /** @return HasMany<PgLider, $this> */
    public function lideres(): HasMany
    {
        return $this->hasMany(PgLider::class);
    }

    /** @return HasMany<PgParticipante, $this> */
    public function participantes(): HasMany
    {
        return $this->hasMany(PgParticipante::class);
    }

    /** @return HasMany<PgReuniao, $this> */
    public function reunioes(): HasMany
    {
        return $this->hasMany(PgReuniao::class);
    }

    /** @param Builder<self> $query */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $query->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->where('congregacao_id', $usuario->congregacao_id));
    }

    /**
     * PGs para o select da ficha. O valor é o nome: é ele que `pg_qual` guarda.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function opcoesDaFicha(User $usuario): array
    {
        $nomes = self::query()->visiveisPara($usuario)->emAtividade()->orderBy('nome')->pluck('nome')->unique()->all();

        return array_map(fn (string $nome): array => ['value' => $nome, 'label' => $nome], array_values($nomes));
    }

    /** @param Builder<self> $query */
    public function scopeEmAtividade(Builder $query): void
    {
        $query->whereIn('status', ['ativo', 'multiplicado']);
    }

    public function liderTitular(): ?PgLider
    {
        return $this->lideres->first(fn (PgLider $l): bool => $l->papel === 'lider' && $l->fim === null);
    }

    /**
     * Quem era o titular naquela data, porque relatorio antigo nao pode sair com o
     * nome de quem assumiu depois. Sem ninguem registrado no dia, vale o titular atual.
     */
    public function liderEm(string $data): ?PgLider
    {
        return $this->lideres
            ->filter(fn (PgLider $l): bool => $l->papel === 'lider'
                && $l->inicio->toDateString() <= $data
                && ($l->fim === null || $l->fim->toDateString() >= $data))
            ->sortByDesc(fn (PgLider $l): string => $l->inicio->toDateString().'-'.str_pad((string) $l->id, 10, '0', STR_PAD_LEFT))
            ->first() ?? $this->liderTitular();
    }
}
