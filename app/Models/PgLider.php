<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vinculo com data: trocar de lider fecha uma linha e abre outra.
 *
 * @property int $id
 * @property int $pequeno_grupo_id
 * @property int $membro_id
 * @property string $papel
 * @property CarbonInterface $inicio
 * @property CarbonInterface|null $fim
 */
#[Fillable(['pequeno_grupo_id', 'membro_id', 'papel', 'inicio', 'fim'])]
class PgLider extends Model
{
    public const PAPEIS = ['lider' => 'Líder', 'auxiliar' => 'Auxiliar', 'em_formacao' => 'Em formação'];

    protected $table = 'pg_lideres';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['inicio' => 'date', 'fim' => 'date'];
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    /** @return BelongsTo<PequenoGrupo, $this> */
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(PequenoGrupo::class, 'pequeno_grupo_id');
    }
}
