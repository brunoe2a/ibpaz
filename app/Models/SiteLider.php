<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Pessoa da lideranca como o site a apresenta. `membro_id` e so vinculo
 * interno: nunca sai na API.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property int|null $membro_id
 * @property string $nome
 * @property string $cargo
 * @property string|null $descricao
 * @property string|null $foto
 * @property string|null $instagram
 * @property int $ordem
 * @property bool $ativo
 */
#[Fillable([
    'congregacao_id', 'membro_id', 'nome', 'cargo', 'descricao', 'foto', 'instagram', 'ordem', 'ativo',
])]
class SiteLider extends Model
{
    use LogsActivity;

    protected $table = 'site_lideres';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'ordem' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('site');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }
}
