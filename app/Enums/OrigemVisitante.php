<?php

namespace App\Enums;

enum OrigemVisitante: string
{
    case Recepcao = 'recepcao';
    case LinkPublico = 'link_publico';
    case Evento = 'evento';
    case Pg = 'pg';

    public function rotulo(): string
    {
        return match ($this) {
            self::Recepcao => 'Recepção',
            self::LinkPublico => 'Link público',
            self::Evento => 'Evento',
            self::Pg => 'Pequeno grupo',
        };
    }
}
