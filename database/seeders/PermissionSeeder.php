<?php

namespace Database\Seeders;

use App\Support\Permissoes;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Cria (ou reconcilia) permissoes e papeis do IBPaz.
 *
 * Idempotente de proposito: roda no entrypoint do container a cada deploy, entao
 * precisa ser seguro repetir. Permissoes novas entram; as que ja existem ficam.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permissoes::todas() as $permissao) {
            Permission::findOrCreate($permissao, 'web');
        }

        // O cache precisa cair aqui tambem: o `syncPermissions` abaixo resolve os
        // nomes pela colecao em memoria, que foi carregada antes destas criacoes.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permissoes::porPapel() as $papel => $permissoes) {
            $role = Role::findOrCreate($papel, 'web');
            $role->syncPermissions($permissoes);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
