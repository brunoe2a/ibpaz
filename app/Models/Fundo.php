<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Dinheiro com destino definido, como Missoes e Construcao.
 *
 * @property int $id
 * @property string $nome
 * @property string|null $descricao
 * @property string $saldo_inicial
 * @property bool $ativo
 */
#[Fillable(['nome', 'descricao', 'saldo_inicial', 'ativo'])]
class Fundo extends Model
{
    protected $table = 'fundos';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['saldo_inicial' => 'decimal:2', 'ativo' => 'boolean'];
    }
}
