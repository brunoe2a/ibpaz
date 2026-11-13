<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Textos, redes, doacao e coordenacao dos PGs que o site mostra de uma congregacao.
 * Endereco, telefone e e-mail nao ficam aqui: vem da propria `Congregacao`.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property string|null $apresentacao
 * @property string|null $missao
 * @property string|null $visao
 * @property list<array{titulo: string, texto: string}>|null $valores
 * @property list<array{titulo: string, texto: string}>|null $notas
 * @property string|null $whatsapp
 * @property string|null $instagram_url
 * @property string|null $facebook_url
 * @property string|null $youtube_url
 * @property string|null $grupo_whatsapp_url
 * @property string|null $mapa_url
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $pix_tipo
 * @property string|null $pix_chave
 * @property string|null $pix_recebedor
 * @property string|null $cnpj
 * @property string|null $pix_qr_imagem
 * @property string|null $pg_coordenacao_nome
 * @property string|null $pg_coordenacao_whatsapp
 * @property string|null $pg_texto
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'congregacao_id', 'apresentacao', 'missao', 'visao', 'valores', 'notas', 'whatsapp',
    'instagram_url', 'facebook_url', 'youtube_url', 'grupo_whatsapp_url', 'mapa_url',
    'latitude', 'longitude', 'pix_tipo', 'pix_chave', 'pix_recebedor', 'cnpj', 'pix_qr_imagem',
    'pg_coordenacao_nome', 'pg_coordenacao_whatsapp', 'pg_texto',
])]
class SiteConfiguracao extends Model
{
    use LogsActivity;

    protected $table = 'site_configuracoes';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['valores' => 'array', 'notas' => 'array'];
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
