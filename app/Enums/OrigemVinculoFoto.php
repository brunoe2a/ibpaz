<?php

namespace App\Enums;

/**
 * Como a pessoa foi marcada na foto.
 *
 * Revogar o consentimento apaga só o que veio de `Facial`: marcação manual não
 * nasceu de dado biométrico.
 */
enum OrigemVinculoFoto: string
{
    case Facial = 'facial';
    case Manual = 'manual';
}
