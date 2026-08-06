<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um membro escalado para servir num turno.
 *
 * @property int $id
 * @property int $escala_refeicao_id
 * @property int $membro_id
 * @property string|null $funcao
 */
#[Fillable(['escala_refeicao_id', 'membro_id', 'funcao'])]
class EscalaRefeicaoEquipe extends Model
{
    protected $table = 'escala_refeicao_equipe';

    /** @return BelongsTo<EscalaRefeicao, $this> */
    public function escala(): BelongsTo
    {
        return $this->belongsTo(EscalaRefeicao::class, 'escala_refeicao_id');
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }
}
