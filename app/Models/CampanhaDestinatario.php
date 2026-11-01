<?php

namespace App\Models;

use App\Models\Concerns\TemPessoa;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $campanha_id
 * @property int|null $membro_id
 * @property int|null $visitante_id
 * @property string $nome
 * @property string|null $endereco
 * @property string $status
 * @property string|null $motivo
 * @property CarbonInterface|null $enviado_em
 * @property string|null $erro
 */
#[Fillable([
    'campanha_id', 'membro_id', 'visitante_id', 'nome', 'endereco', 'status', 'motivo',
    'enviado_em', 'erro',
])]
class CampanhaDestinatario extends Model
{
    use TemPessoa;

    protected $table = 'campanha_destinatarios';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['enviado_em' => 'datetime'];
    }

    /** @return BelongsTo<Campanha, $this> */
    public function campanha(): BelongsTo
    {
        return $this->belongsTo(Campanha::class);
    }
}
