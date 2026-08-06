<?php

namespace App\Enums;

enum TipoProgramacao: string
{
    case Culto = 'culto';
    case Evento = 'evento';
    case Reuniao = 'reuniao';
    case Ensaio = 'ensaio';
    case Outro = 'outro';

    public function rotulo(): string
    {
        return match ($this) {
            self::Culto => 'Culto',
            self::Evento => 'Evento',
            self::Reuniao => 'Reunião',
            self::Ensaio => 'Ensaio',
            self::Outro => 'Outro',
        };
    }

    /** Cor padrão no calendário, quando a programação não define a sua. */
    public function cor(): string
    {
        return match ($this) {
            self::Culto => '#2563eb',
            self::Evento => '#8b5cf6',
            self::Reuniao => '#0ea5e9',
            self::Ensaio => '#f59e0b',
            self::Outro => '#64748b',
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
