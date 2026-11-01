<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $pastor_id
 * @property CarbonInterface $inicio_em
 * @property CarbonInterface $fim_em
 */
#[Fillable(['pastor_id', 'inicio_em', 'fim_em'])]
class GabineteBloqueio extends Model
{
    protected $table = 'gabinete_bloqueios';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['inicio_em' => 'datetime', 'fim_em' => 'datetime'];
    }
}
