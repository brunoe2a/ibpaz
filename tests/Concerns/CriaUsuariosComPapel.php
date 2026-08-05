<?php

namespace Tests\Concerns;

use App\Models\User;
use Database\Seeders\PermissionSeeder;

/**
 * Atalho para os testes de permissao.
 *
 * Quase todo teste de modulo comeca do mesmo jeito: semear as permissoes e criar
 * um usuario com um papel. Sem isto, cada arquivo repetiria as mesmas cinco
 * linhas de preparo antes de chegar no que realmente esta sendo testado.
 */
trait CriaUsuariosComPapel
{
    protected function semearPermissoes(): void
    {
        $this->seed(PermissionSeeder::class);
    }

    protected function usuarioComPapel(string $papel, array $atributos = []): User
    {
        $this->semearPermissoes();

        $usuario = User::factory()->create($atributos);
        $usuario->assignRole($papel);

        return $usuario->fresh();
    }
}
