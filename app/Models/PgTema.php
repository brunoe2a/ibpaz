<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $congregacao_id
 * @property CarbonInterface $data
 * @property string $titulo
 * @property string|null $material_pdf
 * @property string|null $material_antes
 * @property string|null $material_depois
 */
#[Fillable(['congregacao_id', 'data', 'titulo', 'material_pdf', 'material_antes', 'material_depois'])]
class PgTema extends Model
{
    protected $table = 'pg_temas';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'date'];
    }
}
