<?php

namespace App\Policies;

use App\Models\GabineteAcompanhamento;
use App\Models\User;

class GabineteAcompanhamentoPolicy
{
    public function view(User $usuario, GabineteAcompanhamento $acompanhamento): bool
    {
        return $acompanhamento->autor_id === $usuario->id
            || ($acompanhamento->compartilhado && $usuario->can('gabinete.visualizar'));
    }

    public function update(User $usuario, GabineteAcompanhamento $acompanhamento): bool
    {
        return $acompanhamento->autor_id === $usuario->id;
    }
}
