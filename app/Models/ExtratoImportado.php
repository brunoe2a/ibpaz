<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $conta_id
 * @property string $nome_arquivo
 * @property string $formato
 * @property int $total_linhas
 */
#[Fillable(['conta_id', 'nome_arquivo', 'formato', 'periodo_inicio', 'periodo_fim', 'total_linhas', 'importado_por'])]
class ExtratoImportado extends Model
{
    protected $table = 'extratos_importados';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['periodo_inicio' => 'date', 'periodo_fim' => 'date'];
    }
}
