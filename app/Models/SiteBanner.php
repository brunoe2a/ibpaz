<?php

namespace App\Models;

use App\Support\HojeEmCuiaba;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $congregacao_id
 * @property string|null $rotulo
 * @property string $titulo
 * @property string|null $texto
 * @property string|null $botao_texto
 * @property string|null $botao_url
 * @property string $imagem
 * @property int $ordem
 * @property bool $ativo
 * @property CarbonInterface|null $inicio_em
 * @property CarbonInterface|null $fim_em
 */
#[Fillable([
    'congregacao_id', 'rotulo', 'titulo', 'texto', 'botao_texto', 'botao_url',
    'imagem', 'ordem', 'ativo', 'inicio_em', 'fim_em',
])]
class SiteBanner extends Model
{
    use LogsActivity;

    protected $table = 'site_banners';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'inicio_em' => 'date', 'fim_em' => 'date', 'ordem' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('site');
    }

    /**
     * No ar hoje (dia de Cuiaba): ativo e dentro da janela. O fim vale ate o fim do dia.
     *
     * @param  Builder<self>  $query
     */
    public function scopeNoAr(Builder $query): void
    {
        $hoje = HojeEmCuiaba::data();

        $query->where('ativo', true)
            ->where(fn (Builder $q) => $q->whereNull('inicio_em')->orWhere('inicio_em', '<=', $hoje))
            ->where(fn (Builder $q) => $q->whereNull('fim_em')->orWhere('fim_em', '>=', $hoje));
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }
}
