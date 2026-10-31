<?php

namespace App\Enums;

enum StatusPagamento: string
{
    case Aguardando = 'aguardando';
    case Pago = 'pago';
    case Cancelado = 'cancelado';
    case Estornado = 'estornado';

    public function rotulo(): string
    {
        return match ($this) {
            self::Aguardando => 'Aguardando pagamento',
            self::Pago => 'Pago',
            self::Cancelado => 'Cancelado',
            self::Estornado => 'Estornado',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Aguardando => 'warning',
            self::Pago => 'success',
            self::Cancelado => 'neutral',
            self::Estornado => 'info',
        };
    }

    /** A cobrança ainda pode ser paga. */
    public function emAberto(): bool
    {
        return $this === self::Aguardando;
    }
}
