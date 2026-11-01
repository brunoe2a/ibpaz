<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $conta_pagar_id
 * @property string $caminho
 * @property string $nome_original
 * @property int|null $enviado_por
 */
#[Fillable(['conta_pagar_id', 'caminho', 'nome_original', 'enviado_por'])]
class ContaPagarAnexo extends Model
{
    protected $table = 'conta_pagar_anexos';
}
