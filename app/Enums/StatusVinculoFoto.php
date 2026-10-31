<?php

namespace App\Enums;

/**
 * Situação de uma pessoa marcada numa foto.
 *
 * `Recusado` continua no banco de propósito: é o que impede o reconhecimento de
 * sugerir de novo, na próxima análise, a pessoa que alguém já disse não estar ali.
 */
enum StatusVinculoFoto: string
{
    case Sugerido = 'sugerido';
    case Confirmado = 'confirmado';
    case Recusado = 'recusado';

    public function rotulo(): string
    {
        return match ($this) {
            self::Sugerido => 'A confirmar',
            self::Confirmado => 'Confirmado',
            self::Recusado => 'Recusado',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Sugerido => 'warning',
            self::Confirmado => 'success',
            self::Recusado => 'danger',
        };
    }
}
