<?php

namespace App\Enums;

enum StatusTarefa: string
{
    case AFazer = 'a_fazer';
    case EmAndamento = 'em_andamento';
    case Concluida = 'concluida';
    case Cancelada = 'cancelada';

    public function rotulo(): string
    {
        return match ($this) {
            self::AFazer => 'A fazer',
            self::EmAndamento => 'Em andamento',
            self::Concluida => 'Concluída',
            self::Cancelada => 'Cancelada',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::AFazer => 'info',
            self::EmAndamento => 'warning',
            self::Concluida => 'success',
            self::Cancelada => 'neutral',
        };
    }

    public function aberta(): bool
    {
        return in_array($this, [self::AFazer, self::EmAndamento], true);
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
