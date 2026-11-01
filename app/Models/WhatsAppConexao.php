<?php

namespace App\Models;

use App\Services\WhatsApp\EstadoConexao;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Uma instancia da Evolution API, cadastrada pela tela.
 *
 * @property int $id
 * @property string $nome
 * @property int|null $congregacao_id
 * @property string $base_url
 * @property string $api_key
 * @property string $instancia
 * @property string|null $webhook_token_hash
 * @property string|null $webhook_url
 * @property string|null $webhook_eventos
 * @property CarbonInterface|null $webhook_configurado_em
 * @property string $estado
 * @property string|null $numero
 * @property CarbonInterface|null $conectado_em
 * @property CarbonInterface|null $desconectado_em
 * @property CarbonInterface|null $ultimo_evento_em
 * @property CarbonInterface|null $ultima_verificacao_em
 * @property CarbonInterface|null $proximo_envio_em
 * @property bool $padrao
 * @property bool $ativa
 */
#[Fillable(['nome', 'congregacao_id', 'base_url', 'api_key', 'instancia', 'padrao', 'ativa'])]
#[Hidden(['api_key', 'webhook_token_hash'])]
class WhatsAppConexao extends Model
{
    use LogsActivity, SoftDeletes;

    protected $table = 'whatsapp_conexoes';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'webhook_configurado_em' => 'datetime',
            'conectado_em' => 'datetime',
            'desconectado_em' => 'datetime',
            'ultimo_evento_em' => 'datetime',
            'ultima_verificacao_em' => 'datetime',
            'proximo_envio_em' => 'datetime',
            'padrao' => 'boolean',
            'ativa' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nome', 'instancia', 'estado', 'ativa', 'padrao'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('whatsapp');
    }

    /** @return HasMany<WhatsAppMensagem, $this> */
    public function mensagens(): HasMany
    {
        return $this->hasMany(WhatsAppMensagem::class, 'conexao_id');
    }

    public function conectada(): bool
    {
        return $this->estado === EstadoConexao::CONECTADO;
    }

    /** A conexao padrao, ou a primeira ativa. */
    public static function principal(): ?self
    {
        return self::query()->where('ativa', true)->orderByDesc('padrao')->orderBy('id')->first();
    }
}
