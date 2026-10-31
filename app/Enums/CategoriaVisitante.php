<?php

namespace App\Enums;

enum CategoriaVisitante: string
{
    case Visitante = 'visitante';
    case Congregado = 'congregado';

    public function rotulo(): string
    {
        return match ($this) {
            self::Visitante => 'Visitante',
            self::Congregado => 'Congregado',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Visitante => 'info',
            self::Congregado => 'success',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function paraSelect(): array
    {
        return array_map(
            fn (self $caso): array => ['value' => $caso->value, 'label' => $caso->rotulo()],
            self::cases(),
        );
    }
}
