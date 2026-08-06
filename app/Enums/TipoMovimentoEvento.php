<?php

namespace App\Enums;

enum TipoMovimentoEvento: string
{
    case Entrada = 'entrada';
    case Saida = 'saida';

    public function rotulo(): string
    {
        return match ($this) {
            self::Entrada => 'Entrada',
            self::Saida => 'Saída',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Entrada => 'success',
            self::Saida => 'danger',
        };
    }

    /** +1 para entrada, -1 para saída — o sinal que o saldo usa. */
    public function sinal(): int
    {
        return $this === self::Entrada ? 1 : -1;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function paraSelect(): array
    {
        return array_map(
            fn (self $caso): array => ['value' => $caso->value, 'label' => $caso->rotulo()],
            self::cases(),
        );
    }
}
