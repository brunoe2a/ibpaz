<?php

namespace App\Enums;

/**
 * Escolaridade como está na ficha física da IBPaz — "1º, 2º e 3º Grau".
 *
 * O valor guardado (`1grau`) segue a ficha; o rótulo é que ganha o ordinal.
 */
enum Escolaridade: string
{
    case PrimeiroGrau = '1grau';
    case SegundoGrau = '2grau';
    case TerceiroGrau = '3grau';

    public function rotulo(): string
    {
        return match ($this) {
            self::PrimeiroGrau => '1º Grau',
            self::SegundoGrau => '2º Grau',
            self::TerceiroGrau => '3º Grau',
        };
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
