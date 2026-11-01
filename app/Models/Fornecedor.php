<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nome
 * @property string|null $documento
 * @property string|null $telefone
 * @property string|null $email
 * @property string|null $chave_pix
 * @property string|null $observacoes
 * @property bool $ativo
 */
#[Fillable(['nome', 'documento', 'telefone', 'email', 'chave_pix', 'observacoes', 'ativo'])]
class Fornecedor extends Model
{
    protected $table = 'fornecedores';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }
}
