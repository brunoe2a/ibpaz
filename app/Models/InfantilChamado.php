<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $checkin_id
 * @property int|null $responsavel_id
 * @property int|null $chamado_por
 * @property bool $whatsapp_enviado
 */
#[Fillable(['checkin_id', 'responsavel_id', 'chamado_por', 'whatsapp_enviado'])]
class InfantilChamado extends Model
{
    protected $table = 'infantil_chamados';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['whatsapp_enviado' => 'boolean'];
    }
}
