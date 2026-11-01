<?php

namespace App\Services;

use App\Models\Departamento;
use App\Models\User;
use App\Support\Permissoes;

/**
 * A permissao de `lider-departamento` vem do papel; o alcance, do departamento que a
 * pessoa lidera. Quem tem outro papel com o modulo nao passa por este recorte.
 */
class RecorteDeLider
{
    public function __construct(private readonly PublicoDaComunicacao $publico) {}

    public function permite(User $usuario, string $departamento): bool
    {
        $outroPapel = $usuario->hasAnyRole([Permissoes::PAPEL_ADMINISTRADOR, Permissoes::PAPEL_PASTOR, Permissoes::PAPEL_SECRETARIA]);

        if ($outroPapel || ! $usuario->hasRole(Permissoes::PAPEL_LIDER_DEPARTAMENTO)) {
            return true;
        }

        return Departamento::query()
            ->whereIn('id', $this->publico->departamentosDoLider($usuario))
            ->where('nome', $departamento)
            ->exists();
    }
}
