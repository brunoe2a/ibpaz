<?php

namespace App\Models;

use App\Enums\StatusInscricao;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Inscrição num evento — de um membro ou de um visitante.
 *
 * @property int $id
 * @property int $evento_id
 * @property int|null $membro_id
 * @property string|null $nome_visitante
 * @property string|null $telefone_visitante
 * @property CarbonInterface $data_inscricao
 * @property string $valor_pago
 * @property string|null $forma_pagamento
 * @property StatusInscricao $status
 * @property string|null $observacoes
 */
#[Fillable([
    'evento_id', 'membro_id', 'nome_visitante', 'telefone_visitante',
    'data_inscricao', 'valor_pago', 'forma_pagamento', 'status', 'observacoes',
])]
class EventoInscricao extends Model
{
    protected $table = 'evento_inscricoes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data_inscricao' => 'date',
            'valor_pago' => 'decimal:2',
            'status' => StatusInscricao::class,
        ];
    }

    /** @return BelongsTo<Evento, $this> */
    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    /**
     * Movimentos financeiros gerados por esta inscrição.
     *
     * @return MorphMany<EventoMovimento, $this>
     */
    public function movimentos(): MorphMany
    {
        return $this->morphMany(EventoMovimento::class, 'origem');
    }

    /** Nome de quem se inscreveu: o membro ou o visitante. */
    public function nome(): string
    {
        $membro = $this->membro;

        return $membro instanceof Membro
            ? $membro->nome
            : (string) $this->nome_visitante;
    }
}
