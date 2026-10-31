<?php

namespace App\Models;

use App\Enums\TipoAcompanhamento;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $visitante_id
 * @property CarbonInterface $data
 * @property TipoAcompanhamento $tipo
 * @property string|null $resultado
 * @property CarbonInterface|null $proximo_contato_em
 * @property int|null $autor_id
 */
#[Fillable(['visitante_id', 'data', 'tipo', 'resultado', 'proximo_contato_em', 'autor_id'])]
class VisitanteAcompanhamento extends Model
{
    protected $table = 'visitante_acompanhamentos';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data' => 'date',
            'tipo' => TipoAcompanhamento::class,
            'proximo_contato_em' => 'date',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }
}
