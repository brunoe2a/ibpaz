<?php

namespace App\Models;

use App\Enums\StatusInscricao;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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
 * @property string|null $token
 * @property string|null $email
 * @property string|null $documento_hash
 * @property CarbonInterface|null $consentimento_em
 * @property string|null $consentimento_ip
 * @property CarbonInterface|null $pagamento_expira_em
 * @property-read EventoPagamento|null $pagamento
 */
#[Fillable([
    'evento_id', 'membro_id', 'nome_visitante', 'telefone_visitante',
    'data_inscricao', 'valor_pago', 'forma_pagamento', 'status', 'observacoes',
    'token', 'email', 'documento_hash', 'consentimento_em', 'consentimento_ip',
    'pagamento_expira_em',
])]
class EventoInscricao extends Model
{
    protected $table = 'evento_inscricoes';

    /** @var list<string> */
    protected $hidden = ['token', 'documento_hash', 'consentimento_ip'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data_inscricao' => 'date',
            'valor_pago' => 'decimal:2',
            'status' => StatusInscricao::class,
            'consentimento_em' => 'datetime',
            'pagamento_expira_em' => 'datetime',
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

    /** @return HasMany<EventoPagamento, $this> */
    public function pagamentos(): HasMany
    {
        return $this->hasMany(EventoPagamento::class);
    }

    /** @return HasOne<EventoPagamento, $this> */
    public function pagamento(): HasOne
    {
        return $this->hasOne(EventoPagamento::class)->latestOfMany();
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

    /** Inscrição pelo link, pendente e dentro do prazo. */
    public function aguardandoPagamento(): bool
    {
        return $this->status === StatusInscricao::Pendente
            && $this->pagamento_expira_em?->isFuture() === true;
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
