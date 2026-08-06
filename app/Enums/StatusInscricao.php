<?php

namespace App\Enums;

enum StatusInscricao: string
{
    case Pendente = 'pendente';
    case Confirmada = 'confirmada';
    case Cancelada = 'cancelada';

    public function rotulo(): string
    {
        return match ($this) {
            self::Pendente => 'Pendente',
            self::Confirmada => 'Confirmada',
            self::Cancelada => 'Cancelada',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Pendente => 'warning',
            self::Confirmada => 'success',
            self::Cancelada => 'danger',
        };
    }

    /** Inscrições que ocupam vaga. */
    public function ocupaVaga(): bool
    {
        return $this !== self::Cancelada;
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
