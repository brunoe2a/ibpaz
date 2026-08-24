<?php

namespace Tests\Feature\Usuarios;

use App\Models\User;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class UsuarioCrudTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_visitante_e_redirecionado_para_o_login(): void
    {
        $this->get(route('usuarios.index'))->assertRedirect(route('login'));
    }

    public function test_usuario_sem_permissao_recebe_403(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);

        $this->actingAs($lider)
            ->get(route('usuarios.index'))
            ->assertForbidden();
    }

    public function test_administrador_acessa_a_listagem(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)
            ->get(route('usuarios.index'))
            ->assertOk();
    }

    public function test_administrador_cadastra_usuario_com_papel(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->post(route('usuarios.store'), [
            'name' => 'Maria Secretária',
            'email' => 'maria@ibpaz.test',
            'password' => 'Senha@2026',
            'password_confirmation' => 'Senha@2026',
            'papel' => Permissoes::PAPEL_SECRETARIA,
            'ativo' => true,
        ])->assertRedirect();

        $criado = User::firstWhere('email', 'maria@ibpaz.test');

        $this->assertNotNull($criado);
        $this->assertTrue($criado->hasRole(Permissoes::PAPEL_SECRETARIA));
        $this->assertTrue($criado->ativo);
    }

    public function test_email_duplicado_e_recusado(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        User::factory()->create(['email' => 'repetido@ibpaz.test']);

        $this->actingAs($admin)->post(route('usuarios.store'), [
            'name' => 'Outro',
            'email' => 'repetido@ibpaz.test',
            'password' => 'Senha@2026',
            'password_confirmation' => 'Senha@2026',
            'papel' => Permissoes::PAPEL_SECRETARIA,
        ])->assertSessionHasErrors('email');
    }

    public function test_senha_fraca_e_recusada(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->post(route('usuarios.store'), [
            'name' => 'Fraco',
            'email' => 'fraco@ibpaz.test',
            'password' => '12345678',
            'password_confirmation' => '12345678',
            'papel' => Permissoes::PAPEL_SECRETARIA,
        ])->assertSessionHasErrors('password');
    }

    public function test_secretaria_nao_cadastra_usuario(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $this->actingAs($secretaria)->post(route('usuarios.store'), [
            'name' => 'Tentativa',
            'email' => 'tentativa@ibpaz.test',
            'password' => 'Senha@2026',
            'password_confirmation' => 'Senha@2026',
            'papel' => Permissoes::PAPEL_SECRETARIA,
        ])->assertForbidden();
    }

    public function test_usuario_nao_exclui_a_si_mesmo(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)
            ->delete(route('usuarios.destroy', $admin))
            ->assertRedirect();

        $this->assertNotSoftDeleted($admin);
    }

    public function test_ultimo_administrador_nao_pode_ser_excluido(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $outroAdmin = User::factory()->create();
        $outroAdmin->assignRole(Permissoes::PAPEL_ADMINISTRADOR);

        // Com dois administradores, remover um e permitido.
        $this->actingAs($admin)
            ->delete(route('usuarios.destroy', $outroAdmin))
            ->assertRedirect();
        $this->assertSoftDeleted($outroAdmin);

        // Sobrou um. Um segundo administrador tenta remover o ultimo restante.
        $novoAdmin = User::factory()->create();
        $novoAdmin->assignRole(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($novoAdmin)
            ->delete(route('usuarios.destroy', $novoAdmin))
            ->assertRedirect();
        $this->assertNotSoftDeleted($novoAdmin);
    }

    public function test_ultimo_administrador_nao_pode_ser_desativado(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $outroAdmin = User::factory()->create();
        $outroAdmin->assignRole(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)
            ->post(route('usuarios.status', $outroAdmin))
            ->assertRedirect();

        $this->assertFalse($outroAdmin->fresh()->ativo);
    }

    public function test_usuario_desativado_perde_o_acesso_na_hora(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $secretaria = User::factory()->create(['ativo' => false]);
        $secretaria->assignRole(Permissoes::PAPEL_SECRETARIA);

        $this->actingAs($secretaria)
            ->get(route('usuarios.index'))
            ->assertRedirect(route('login'));

        // O administrador ativo continua entrando normalmente.
        $this->actingAs($admin)->get(route('usuarios.index'))->assertOk();
    }

    public function test_redefinir_senha_troca_o_hash_e_retorna_a_senha_uma_vez(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $alvo = User::factory()->create();
        $alvo->assignRole(Permissoes::PAPEL_SECRETARIA);
        $hashAntigo = $alvo->password;

        // `assertInertiaFlash`, nao `assertSessionHas`: a senha so serve se
        // chegar em `page.flash`, que e de onde `Usuarios/Index.vue` a le para
        // mostrar uma unica vez. A assercao antiga olhava a sessao do Laravel
        // e passava com o administrador vendo tela nenhuma — a senha e gerada,
        // hasheada e descartada, entao ninguem mais consegue recupera-la.
        $this->actingAs($admin)
            ->post(route('usuarios.redefinir-senha', $alvo))
            ->assertRedirect()
            ->assertInertiaFlash('senha_temporaria.usuario', $alvo->name)
            ->assertInertiaFlash('senha_temporaria.senha');

        $this->assertNotSame($hashAntigo, $alvo->fresh()->password);
    }

    public function test_edicao_registra_atividade_no_activity_log(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $alvo = User::factory()->create(['name' => 'Nome Antigo']);
        $alvo->assignRole(Permissoes::PAPEL_SECRETARIA);

        $this->actingAs($admin)->put(route('usuarios.update', $alvo), [
            'name' => 'Nome Novo',
            'email' => $alvo->email,
            'papel' => Permissoes::PAPEL_SECRETARIA,
            'ativo' => true,
        ])->assertRedirect();

        $this->assertSame('Nome Novo', $alvo->fresh()->name);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'usuario',
            'subject_id' => $alvo->id,
        ]);
    }

    public function test_pastor_nao_pode_deletar_usuarios(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $alvo = User::factory()->create();

        $this->actingAs($pastor)
            ->delete(route('usuarios.destroy', $alvo))
            ->assertForbidden();

        // Mas continua podendo editar.
        $this->actingAs($pastor)->put(route('usuarios.update', $alvo), [
            'name' => 'Editado pelo pastor',
            'email' => $alvo->email,
            'papel' => Permissoes::PAPEL_SECRETARIA,
            'ativo' => true,
        ])->assertRedirect();

        $this->assertSame('Editado pelo pastor', $alvo->fresh()->name);
    }
}
