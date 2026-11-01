<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nome
 * @property string $tipo
 * @property int $vida_util_meses
 * @property bool $ativa
 */
#[Fillable(['nome', 'tipo', 'vida_util_meses', 'ativa'])]
class PatrimonioCategoria extends Model
{
    public const TIPOS = ['movel' => 'Móvel', 'imovel' => 'Imóvel', 'equipamento' => 'Equipamento', 'veiculo' => 'Veículo', 'instrumento' => 'Instrumento'];

    protected $table = 'patrimonio_categorias';

    protected $attributes = ['ativa' => true, 'vida_util_meses' => 120];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativa' => 'boolean'];
    }
}
