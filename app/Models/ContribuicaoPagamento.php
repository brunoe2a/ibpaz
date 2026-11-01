<?php

namespace App\Models;

use App\Contracts\CobrancaDoGateway;
use App\Models\Concerns\TemPessoa;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Uma tentativa, uma ordem no Mercado Pago. Recusou, comeca outra: e isso que deixa
 * o formulario publico sem jeito de virar teste de cartao em serie no mesmo token.
 *
 * @property int $id
 * @property string $token
 * @property int $congregacao_id
 * @property int|null $membro_id
 * @property int|null $visitante_id
 * @property int $tipo_id
 * @property string $valor
 * @property string $metodo
 * @property string $canal
 * @property string $status
 * @property string|null $gateway_id
 * @property CarbonInterface|null $ordem_criada_em
 * @property string|null $pix_copia_e_cola
 * @property string|null $pix_qr_base64
 * @property bool $conferir
 * @property string|null $nome_informado
 * @property string|null $email
 * @property CarbonInterface|null $pago_em
 * @property int|null $contribuicao_id
 * @property CarbonInterface|null $consentimento_em
 * @property string|null $consentimento_ip
 */
#[Fillable([
    'token', 'congregacao_id', 'membro_id', 'visitante_id', 'tipo_id', 'valor', 'metodo', 'canal',
    'status', 'gateway_id', 'ordem_criada_em', 'pix_copia_e_cola', 'pix_qr_base64', 'conferir',
    'nome_informado', 'email', 'pago_em', 'contribuicao_id', 'consentimento_em', 'consentimento_ip',
])]
class ContribuicaoPagamento extends Model implements CobrancaDoGateway
{
    use TemPessoa;

    public const AGUARDANDO = 'aguardando';

    public const APROVADO = 'aprovado';

    public const RECUSADO = 'recusado';

    public const CANCELADO = 'cancelado';

    public const ESTORNADO = 'estornado';

    public const ROTULOS_STATUS = [
        self::AGUARDANDO => 'Aguardando', self::APROVADO => 'Aprovado', self::RECUSADO => 'Recusado',
        self::CANCELADO => 'Cancelado', self::ESTORNADO => 'Estornado',
    ];

    private const PREFIXO_REFERENCIA = 'contribuicao-pagamento-';

    protected $table = 'contribuicao_pagamentos';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'valor' => 'decimal:2', 'conferir' => 'boolean', 'pago_em' => 'datetime',
            'ordem_criada_em' => 'datetime', 'consentimento_em' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $pagamento): void {
            $pagamento->token = $pagamento->token ?: Str::random(48);
        });
    }

    /** @return BelongsTo<ContribuicaoTipo, $this> */
    public function tipo(): BelongsTo
    {
        return $this->belongsTo(ContribuicaoTipo::class, 'tipo_id');
    }

    /** @return BelongsTo<Contribuicao, $this> */
    public function contribuicao(): BelongsTo
    {
        return $this->belongsTo(Contribuicao::class);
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
        return 'ibpaz-contribuicao-'.$this->id;
    }

    public static function idDaReferencia(string $referencia): ?int
    {
        return preg_match('/^'.self::PREFIXO_REFERENCIA.'(\d+)$/', $referencia, $partes) === 1
            ? (int) $partes[1]
            : null;
    }
}
