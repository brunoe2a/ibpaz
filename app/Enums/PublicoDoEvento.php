<?php

namespace App\Enums;

enum PublicoDoEvento: string
{
    case Todos = 'todos';
    case Membros = 'membros';

    public function rotulo(): string
    {
        return match ($this) {
            self::Todos => 'Membros e visitantes',
            self::Membros => 'Somente membros',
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
