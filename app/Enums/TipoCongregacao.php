<?php

namespace App\Enums;

enum TipoCongregacao: string
{
    case Sede = 'sede';
    case Filial = 'filial';

    public function rotulo(): string
    {
        return match ($this) {
            self::Sede => 'Sede',
            self::Filial => 'Filial',
        };
    }

    /** Tom do StatusTag no frontend. */
    public function tom(): string
    {
        return match ($this) {
            self::Sede => 'purple',
            self::Filial => 'info',
        };
    }

    /**
     * Lista pronta para selects do frontend.
     *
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
