<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Mural do painel e do portal.
 *
 * @property int $id
 * @property int|null $congregacao_id
 * @property string $titulo
 * @property string $corpo
 * @property array{departamento_ids?: list<int>}|null $publico
 * @property CarbonInterface $inicio_em
 * @property CarbonInterface|null $fim_em
 * @property bool $fixado
 * @property int|null $autor_id
 */
#[Fillable(['congregacao_id', 'titulo', 'corpo', 'publico', 'inicio_em', 'fim_em', 'fixado', 'autor_id'])]
class Recado extends Model
{
    use LogsActivity, SoftDeletes;

    protected $table = 'recados';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'publico' => 'array',
            'inicio_em' => 'datetime',
            'fim_em' => 'datetime',
            'fixado' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['titulo', 'inicio_em', 'fim_em', 'fixado'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('recado');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function leitores(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'recado_leituras')->withPivot('lido_em');
    }

    /** @param Builder<self> $query */
    public function scopeNoAr(Builder $query): void
    {
        $query->where('inicio_em', '<=', now())
            ->where(fn (Builder $fim) => $fim->whereNull('fim_em')->orWhere('fim_em', '>=', now()));
    }

    /**
     * O que esta pessoa pode ler. Quem cuida da comunicacao ve o mural inteiro da
     * congregacao; os demais, o geral e o dos departamentos em que estao.
     *
     * @param  Builder<self>  $query
     */
    public function scopeParaUsuario(Builder $query, User $usuario): void
    {
        $congregacaoId = $usuario->congregacao_id ?? $usuario->membro?->congregacao_id;

        // Conta de portal costuma nascer sem congregacao, o que no painel significaria
        // ver a igreja inteira. Aqui quem manda e a ficha da pessoa.
        if ($usuario->ehSomenteMembro() || ! $usuario->veTodasCongregacoes()) {
            $query->where(fn (Builder $alvo) => $alvo->whereNull('congregacao_id')->orWhere('congregacao_id', $congregacaoId));
        }

        if ($usuario->can('comunicacao.visualizar')) {
            return;
        }

        $departamentos = $usuario->membro_id === null ? collect() : DepartamentoParticipante::query()
            ->ativos()
            ->where('membro_id', $usuario->membro_id)
            ->pluck('departamento_id');

        $query->where(function (Builder $alvo) use ($departamentos): void {
            $alvo->whereNull('publico')->orWhereJsonLength('publico->departamento_ids', 0);

            foreach ($departamentos as $departamento) {
                $alvo->orWhereJsonContains('publico->departamento_ids', $departamento);
            }
        });
    }
}
