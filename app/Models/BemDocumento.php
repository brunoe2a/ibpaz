<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $bem_id
 * @property string $caminho
 * @property string $nome_original
 * @property int|null $enviado_por
 */
#[Fillable(['bem_id', 'caminho', 'nome_original', 'enviado_por'])]
class BemDocumento extends Model
{
    protected $table = 'bem_documentos';
}
