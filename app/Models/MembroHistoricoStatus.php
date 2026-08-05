<?php

namespace App\Models;

use App\Enums\StatusMembro;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma linha por mudanca de status do membro.
 *
 * @property int $id
 * @property int $membro_id
 * @property StatusMembro|null $status_anterior
 * @property StatusMembro $status_novo
 * @property CarbonInterface $data
 * @property string|null $motivo
 * @property int|null $registrado_por
 */
#[Fillable(['membro_id', 'status_anterior', 'status_novo', 'data', 'motivo', 'registrado_por'])]
class MembroHistoricoStatus extends Model
{
    protected $table = 'membro_historico_status';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status_anterior' => StatusMembro::class,
            'status_novo' => StatusMembro::class,
            'data' => 'date',
        ];
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    /** @return BelongsTo<User, $this> */
    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
