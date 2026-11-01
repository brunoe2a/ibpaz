<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nome
 * @property int $plano_conta_id
 * @property int|null $fundo_id
 * @property bool $ativo
 */
#[Fillable(['nome', 'plano_conta_id', 'fundo_id', 'ativo'])]
class ContribuicaoTipo extends Model
{
    protected $table = 'contribuicao_tipos';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }
}
