<?php

namespace App\Models;

use App\Models\Concerns\TemPessoa;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quem deu quanto. Sem LogsActivity de proposito: o valor por pessoa nao vai para
 * log que outros papeis leem. O que se registra e a consulta, nao o dado.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property int|null $membro_id
 * @property int|null $visitante_id
 * @property int $tipo_id
 * @property string $valor
 * @property CarbonInterface $data
 * @property string $forma
 * @property string $origem
 * @property int|null $contagem_id
 * @property int|null $lancamento_id
 * @property int|null $registrado_por
 * @property CarbonInterface|null $estornada_em
 */
#[Fillable([
    'congregacao_id', 'membro_id', 'visitante_id', 'tipo_id', 'valor', 'data', 'forma', 'origem',
    'contagem_id', 'lancamento_id', 'registrado_por', 'estornada_em',
])]
class Contribuicao extends Model
{
    use TemPessoa;

    protected $table = 'contribuicoes';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['valor' => 'decimal:2', 'data' => 'date', 'estornada_em' => 'datetime'];
    }

    /** @return BelongsTo<ContribuicaoTipo, $this> */
    public function tipo(): BelongsTo
    {
        return $this->belongsTo(ContribuicaoTipo::class, 'tipo_id');
    }

    /** @return BelongsTo<Lancamento, $this> */
    public function lancamento(): BelongsTo
    {
        return $this->belongsTo(Lancamento::class);
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @param Builder<self> $query */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $query->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->where('congregacao_id', $usuario->congregacao_id));
    }

    /** @param Builder<self> $query */
    public function scopeValidas(Builder $query): void
    {
        $query->whereNull('estornada_em');
    }
}
