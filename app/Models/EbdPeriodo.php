<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $congregacao_id
 * @property string $nome
 * @property CarbonInterface $inicio
 * @property CarbonInterface $fim
 * @property string $status
 */
#[Fillable(['congregacao_id', 'nome', 'inicio', 'fim', 'status'])]
class EbdPeriodo extends Model
{
    public const ROTULOS_STATUS = ['planejado' => 'Planejado', 'ativo' => 'Ativo', 'encerrado' => 'Encerrado'];

    protected $table = 'ebd_periodos';

    protected $attributes = ['status' => 'planejado'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['inicio' => 'date', 'fim' => 'date'];
    }

    /** @param Builder<self> $query */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $query->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->where('congregacao_id', $usuario->congregacao_id));
    }
}
