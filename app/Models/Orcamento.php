<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $congregacao_id
 * @property int $ano
 * @property string $status
 * @property CarbonInterface|null $aprovado_em
 */
#[Fillable(['congregacao_id', 'ano', 'status', 'aprovado_em'])]
class Orcamento extends Model
{
    use LogsActivity;

    protected $table = 'orcamentos';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['aprovado_em' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges()->useLogName('orcamento');
    }

    /** @return HasMany<OrcamentoItem, $this> */
    public function itens(): HasMany
    {
        return $this->hasMany(OrcamentoItem::class);
    }
}
