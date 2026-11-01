<?php

namespace App\Policies;

use App\Models\GabineteAtendimento;
use App\Models\User;

/** Mesma regra de `GabineteAtendimento::scopeVisiveisPara`. Dois pastores nao se leem. */
class GabineteAtendimentoPolicy
{
    public function view(User $usuario, GabineteAtendimento $atendimento): bool
    {
        return $atendimento->autor_id === $usuario->id
            || ($atendimento->compartilhado && $usuario->can('gabinete.visualizar'));
    }

    public function update(User $usuario, GabineteAtendimento $atendimento): bool
    {
        return $atendimento->autor_id === $usuario->id;
    }

    public function imprimir(User $usuario, GabineteAtendimento $atendimento): bool
    {
        return $atendimento->autor_id === $usuario->id;
    }
}
