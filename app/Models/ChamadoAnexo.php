<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Foto ou anexo de um chamado — o "antes" e o "depois".
 *
 * @property int $id
 * @property int $chamado_manutencao_id
 * @property string $caminho
 * @property string|null $nome_original
 * @property string $momento
 * @property int|null $enviado_por
 */
#[Fillable(['chamado_manutencao_id', 'caminho', 'nome_original', 'momento', 'enviado_por'])]
class ChamadoAnexo extends Model
{
    protected $table = 'chamado_anexos';

    /** @return BelongsTo<ChamadoManutencao, $this> */
    public function chamado(): BelongsTo
    {
        return $this->belongsTo(ChamadoManutencao::class, 'chamado_manutencao_id');
    }
}
