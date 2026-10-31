<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Presença num dia do evento.
 *
 * @property int $id
 * @property int $evento_id
 * @property int|null $evento_inscricao_id
 * @property string|null $nome_avulso
 * @property CarbonInterface $data
 * @property bool $presente
 * @property CarbonInterface|null $entrada_em
 * @property int|null $entrada_por
 * @property string|null $entrada_origem
 */
#[Fillable([
    'evento_id', 'evento_inscricao_id', 'nome_avulso', 'data', 'presente',
    'entrada_em', 'entrada_por', 'entrada_origem',
])]
class EventoPresenca extends Model
{
    protected $table = 'evento_presencas';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data' => 'date', 'presente' => 'boolean', 'entrada_em' => 'datetime'];
    }

    /** @return BelongsTo<Evento, $this> */
    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    /** @return BelongsTo<EventoInscricao, $this> */
    public function inscricao(): BelongsTo
    {
        return $this->belongsTo(EventoInscricao::class, 'evento_inscricao_id');
    }

    /** Nome na lista: o do inscrito ou o avulso de quem apareceu sem inscrição. */
    public function nome(): string
    {
        $inscricao = $this->inscricao;

        return $inscricao instanceof EventoInscricao
            ? $inscricao->nome()
            : (string) $this->nome_avulso;
    }
}
