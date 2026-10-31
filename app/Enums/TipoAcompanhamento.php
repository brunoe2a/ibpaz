<?php

namespace App\Enums;

enum TipoAcompanhamento: string
{
    case Ligacao = 'ligacao';
    case WhatsApp = 'whatsapp';
    case Visita = 'visita';
    case Pg = 'pg';
    case Outro = 'outro';

    public function rotulo(): string
    {
        return match ($this) {
            self::Ligacao => 'Ligação',
            self::WhatsApp => 'WhatsApp',
            self::Visita => 'Visita',
            self::Pg => 'Pequeno grupo',
            self::Outro => 'Outro',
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
