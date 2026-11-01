<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $aula_id
 * @property int $matricula_id
 * @property string $status
 */
#[Fillable(['aula_id', 'matricula_id', 'status'])]
class EbdPresenca extends Model
{
    public const STATUS = ['presente', 'falta', 'justificada'];

    protected $table = 'ebd_presencas';
}
