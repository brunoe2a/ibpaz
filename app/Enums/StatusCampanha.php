<?php

namespace App\Enums;

enum StatusCampanha: string
{
    case Rascunho = 'rascunho';
    case Agendada = 'agendada';
    case Enviando = 'enviando';
    case Concluida = 'concluida';
    case Cancelada = 'cancelada';

    public function rotulo(): string
    {
        return match ($this) {
            self::Rascunho => 'Rascunho',
            self::Agendada => 'Agendada',
            self::Enviando => 'Enviando',
            self::Concluida => 'Concluída',
            self::Cancelada => 'Interrompida',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Rascunho => 'neutral',
            self::Agendada => 'info',
            self::Enviando => 'warning',
            self::Concluida => 'success',
            self::Cancelada => 'danger',
        };
    }

    public function podeEditar(): bool
    {
        return in_array($this, [self::Rascunho, self::Agendada], true);
    }
}
