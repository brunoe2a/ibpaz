<?php

namespace App\Models;

use App\Contracts\CobrancaDoGateway;
use App\Enums\StatusPagamento;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Cobrança de uma inscrição pública, ligada a uma ordem do Mercado Pago.
 *
 * @property int $id
 * @property int $evento_inscricao_id
 * @property string $gateway
 * @property string|null $gateway_id
 * @property StatusPagamento $status
 * @property string $valor
 * @property string $metodo
 * @property string|null $pix_copia_e_cola
 * @property string|null $pix_qr_base64
 * @property CarbonInterface|null $pago_em
 * @property bool $requer_revisao
 */
#[Fillable([
    'evento_inscricao_id', 'gateway', 'gateway_id', 'metodo', 'status', 'valor',
    'pix_copia_e_cola', 'pix_qr_base64', 'pago_em', 'requer_revisao',
])]
class EventoPagamento extends Model implements CobrancaDoGateway
{
    use LogsActivity;

    private const PREFIXO_REFERENCIA = 'evento-pagamento-';

    protected $table = 'evento_pagamentos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StatusPagamento::class,
            'valor' => 'decimal:2',
            'pago_em' => 'datetime',
            'requer_revisao' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'valor', 'requer_revisao'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('evento');
    }

    /** @return BelongsTo<EventoInscricao, $this> */
    public function inscricao(): BelongsTo
    {
        return $this->belongsTo(EventoInscricao::class, 'evento_inscricao_id');
    }

    public function referenciaExterna(): string
    {
        return self::PREFIXO_REFERENCIA.$this->id;
    }

    public function valorDaCobranca(): string
    {
        return number_format((float) $this->valor, 2, '.', '');
    }

    public function chaveDeIdempotencia(): string
    {
        return 'ibpaz-cobranca-'.$this->id;
    }

    /** Devolve null para ordem criada à mão no painel do Mercado Pago. */
    public static function idDaReferencia(string $referencia): ?int
    {
        return preg_match('/^'.self::PREFIXO_REFERENCIA.'(\d+)$/', $referencia, $partes) === 1
            ? (int) $partes[1]
            : null;
    }
}
