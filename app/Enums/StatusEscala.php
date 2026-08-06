<?php

namespace App\Enums;

enum StatusEscala: string
{
    case Planejada = 'planejada';
    case Confirmada = 'confirmada';
    case Realizada = 'realizada';
    case Cancelada = 'cancelada';

    public function rotulo(): string
    {
        return match ($this) {
            self::Planejada => 'Planejada',
            self::Confirmada => 'Confirmada',
            self::Realizada => 'Realizada',
            self::Cancelada => 'Cancelada',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Planejada => 'neutral',
            self::Confirmada => 'info',
            self::Realizada => 'success',
            self::Cancelada => 'danger',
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
