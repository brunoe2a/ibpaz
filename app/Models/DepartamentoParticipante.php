<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Participação de um membro num departamento.
 *
 * Sair não apaga o vínculo — preenche `data_saida`. O histórico de quem passou
 * pelo departamento é parte do valor do cadastro.
 *
 * @property int $id
 * @property int $departamento_id
 * @property int $membro_id
 * @property CarbonInterface $data_entrada
 * @property CarbonInterface|null $data_saida
 * @property string|null $funcao
 */
#[Fillable(['departamento_id', 'membro_id', 'data_entrada', 'data_saida', 'funcao'])]
class DepartamentoParticipante extends Model
{
    protected $table = 'departamento_participantes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data_entrada' => 'date',
            'data_saida' => 'date',
        ];
    }

    /** @return BelongsTo<Departamento, $this> */
    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    public function estaAtivo(): bool
    {
        return $this->data_saida === null;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeAtivos(Builder $query): void
    {
        $query->whereNull('data_saida');
    }
}
