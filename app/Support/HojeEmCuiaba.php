<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * "Hoje" da igreja. O app roda em UTC, e entre 20h e 24h em Cuiaba o dia de UTC ja
 * virou: banner que termina hoje sumiria do site a noite, e a agenda comecaria no dia
 * seguinte. Toda conta de "hoje" da API do site passa por aqui.
 */
final class HojeEmCuiaba
{
    public const FUSO = 'America/Cuiaba';

    /** Data de hoje em Cuiaba, `Y-m-d`. */
    public static function data(): string
    {
        return self::inicio()->toDateString();
    }

    /** Meia-noite de hoje em Cuiaba, ja no fuso de Cuiaba. */
    public static function inicio(): CarbonImmutable
    {
        return CarbonImmutable::now(self::FUSO)->startOfDay();
    }
}
