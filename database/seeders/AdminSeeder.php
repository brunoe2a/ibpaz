<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Permissoes;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Administrador inicial do sistema.
 *
 * Os dados vem do .env via config/ibpaz.php para que nenhuma credencial viva no
 * repositorio. Se a senha nao for informada, sorteamos uma e a imprimimos no
 * console — melhor um segredo aleatorio visivel uma vez do que um padrao
 * conhecido que ninguem troca.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = (string) config('ibpaz.admin.email');
        $nome = (string) config('ibpaz.admin.nome');
        $senha = (string) config('ibpaz.admin.senha');
        $senhaGerada = false;

        if ($senha === '') {
            $senha = Str::password(16);
            $senhaGerada = true;
        }

        $admin = User::withTrashed()->firstWhere('email', $email);

        if ($admin === null) {
            $admin = new User;
            $admin->email = $email;
            $admin->password = Hash::make($senha);
            $admin->email_verified_at = now();
        }

        $admin->name = $nome;
        $admin->ativo = true;
        $admin->deleted_at = null;
        $admin->save();

        if (! $admin->hasRole(Permissoes::PAPEL_ADMINISTRADOR)) {
            $admin->assignRole(Permissoes::PAPEL_ADMINISTRADOR);
        }

        $this->command->info("Administrador pronto: {$email}");

        if ($senhaGerada) {
            $this->command->warn("Senha gerada (anote agora, nao sera exibida de novo): {$senha}");
        }
    }
}
