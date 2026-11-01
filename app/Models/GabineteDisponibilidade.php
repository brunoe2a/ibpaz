<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $pastor_id
 * @property int $dia_semana
 * @property string $inicio
 * @property string $fim
 * @property int $duracao_minutos
 * @property bool $ativa
 */
#[Fillable(['pastor_id', 'dia_semana', 'inicio', 'fim', 'duracao_minutos', 'ativa'])]
class GabineteDisponibilidade extends Model
{
    protected $table = 'gabinete_disponibilidades';

    protected $attributes = ['ativa' => true, 'duracao_minutos' => 60];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativa' => 'boolean'];
    }
}
