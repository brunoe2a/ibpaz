<?php

namespace App\Enums;

/**
 * Turno da refeição.
 *
 * Hoje a IBPaz só serve no domingo (manhã e noite), mas a data completa é
 * guardada na escala — então o dia da semana não está preso ao enum e um
 * almoço de sábado entra sem migration.
 */
enum TurnoRefeicao: string
{
    case Manha = 'manha';
    case Noite = 'noite';

    public function rotulo(): string
    {
        return match ($this) {
            self::Manha => 'Manhã',
            self::Noite => 'Noite',
        };
    }

    /** Rótulo como a igreja fala, quando a data cai num domingo. */
    public function rotuloDeDomingo(): string
    {
        return match ($this) {
            self::Manha => 'Domingo Manhã',
            self::Noite => 'Domingo Noite',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Manha => 'warning',
            self::Noite => 'purple',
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
