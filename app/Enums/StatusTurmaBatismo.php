<?php

namespace App\Enums;

enum StatusTurmaBatismo: string
{
    case Aberta = 'aberta';
    case Encerrada = 'encerrada';

    public function rotulo(): string
    {
        return match ($this) {
            self::Aberta => 'Aberta',
            self::Encerrada => 'Encerrada',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Aberta => 'success',
            self::Encerrada => 'neutral',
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
