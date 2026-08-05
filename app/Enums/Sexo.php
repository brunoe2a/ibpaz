<?php

namespace App\Enums;

enum Sexo: string
{
    case Feminino = 'F';
    case Masculino = 'M';

    public function rotulo(): string
    {
        return match ($this) {
            self::Feminino => 'Feminino',
            self::Masculino => 'Masculino',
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
