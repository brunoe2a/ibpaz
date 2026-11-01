<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * O relatorio do lider. Reuniao nao realizada tambem e relatorio.
 *
 * @property int $id
 * @property int $pequeno_grupo_id
 * @property CarbonInterface $data
 * @property bool $realizada
 * @property string|null $motivo_nao_realizada
 * @property int|null $tema_id
 * @property string|null $tema_livre
 * @property int $crentes_maiores_12
 * @property int $crentes_menores_12
 * @property int $nao_crentes_maiores_12
 * @property int $nao_crentes_menores_12
 * @property int $total
 * @property string|null $obs_presenca
 * @property string|null $obs_licao
 * @property string|null $pedidos_oracao
 * @property int|null $lancado_por
 * @property bool $importado_do_legado
 */
#[Fillable([
    'pequeno_grupo_id', 'data', 'realizada', 'motivo_nao_realizada', 'tema_id', 'tema_livre',
    'crentes_maiores_12', 'crentes_menores_12', 'nao_crentes_maiores_12', 'nao_crentes_menores_12',
    'total', 'obs_presenca', 'obs_licao', 'pedidos_oracao', 'lancado_por', 'importado_do_legado',
])]
class PgReuniao extends Model
{
    public const CONTADORES = ['crentes_maiores_12', 'crentes_menores_12', 'nao_crentes_maiores_12', 'nao_crentes_menores_12'];

    protected $table = 'pg_reunioes';

    /** @var list<string> */
    protected $hidden = ['pedidos_oracao', 'obs_presenca'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'date', 'realizada' => 'boolean', 'importado_do_legado' => 'boolean'];
    }

    /** @return BelongsTo<PequenoGrupo, $this> */
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(PequenoGrupo::class, 'pequeno_grupo_id');
    }

    /** @return BelongsTo<PgTema, $this> */
    public function tema(): BelongsTo
    {
        return $this->belongsTo(PgTema::class, 'tema_id');
    }

    /** @return HasMany<PgPresenca, $this> */
    public function presencas(): HasMany
    {
        return $this->hasMany(PgPresenca::class, 'reuniao_id');
    }
}
