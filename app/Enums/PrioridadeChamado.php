<?php

namespace App\Enums;

enum PrioridadeChamado: string
{
    case Baixa = 'baixa';
    case Media = 'media';
    case Alta = 'alta';
    case Urgente = 'urgente';

    public function rotulo(): string
    {
        return match ($this) {
            self::Baixa => 'Baixa',
            self::Media => 'Média',
            self::Alta => 'Alta',
            self::Urgente => 'Urgente',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Baixa => 'neutral',
            self::Media => 'info',
            self::Alta => 'warning',
            self::Urgente => 'danger',
        };
    }

    /** Peso para ordenar a fila: o urgente sobe. */
    public function peso(): int
    {
        return match ($this) {
            self::Urgente => 4,
            self::Alta => 3,
            self::Media => 2,
            self::Baixa => 1,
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
