<?php

namespace App\Support;

/** Rotulos dos dias (0 = domingo), usados pela API do site. */
final class DiasDaSemana
{
    public const ROTULOS = [
        0 => 'Domingo', 1 => 'Segunda-feira', 2 => 'Terça-feira', 3 => 'Quarta-feira',
        4 => 'Quinta-feira', 5 => 'Sexta-feira', 6 => 'Sábado',
    ];

    public static function rotulo(?int $dia): ?string
    {
        return $dia === null ? null : (self::ROTULOS[$dia] ?? null);
    }
}
