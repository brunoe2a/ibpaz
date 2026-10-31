<?php

namespace Tests\Feature\Congregacoes;

use App\Enums\TipoCongregacao;
use App\Models\Congregacao;
use App\Models\Evento;
use App\Models\Setor;
use App\Models\User;
use App\Support\Permissoes;
use Database\Seeders\CongregacaoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class CongregacaoCrudTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private function sede(): Congregacao
    {
        return Congregacao::create([
            'nome' => 'IBPaz Sede',
            'tipo' => TipoCongregacao::Sede,
            'ativa' => true,
        ]);
    }

    public function test_seeder_cria_a_sede_e_e_idempotente(): void
    {
        $this->seed(CongregacaoSeeder::class);
        $this->seed(CongregacaoSeeder::class);

        $this->assertSame(1, Congregacao::where('tipo', TipoCongregacao::Sede)->count());
        $this->assertSame('IBPaz Sede', Congregacao::sede()->nome);
    }

    public function test_usuario_sem_permissao_recebe_403(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);

        $this->actingAs($lider)
            ->get(route('congregacoes.index'))
            ->assertForbidden();
    }

    public function test_secretaria_visualiza_mas_nao_cadastra(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $this->actingAs($secretaria)
            ->get(route('congregacoes.index'))
            ->assertOk();

        $this->actingAs($secretaria)->post(route('congregacoes.store'), [
            'nome' => 'Filial Nova',
            'tipo' => TipoCongregacao::Filial->value,
        ])->assertForbidden();
    }

    public function test_administrador_cadastra_filial(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $this->sede();

        $this->actingAs($admin)->post(route('congregacoes.store'), [
            'nome' => 'IBPaz Filial Jardim Europa',
            'tipo' => TipoCongregacao::Filial->value,
            'cidade' => 'Cuiabá',
            'estado' => 'mt',
            'cep' => '78.000-000',
            'telefone' => '(65) 99999-8888',
            'ativa' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $filial = Congregacao::firstWhere('nome', 'IBPaz Filial Jardim Europa');

        $this->assertNotNull($filial);
        // Mascaras nao chegam ao banco; UF entra em caixa alta.
        $this->assertSame('78000000', $filial->cep);
        $this->assertSame('65999998888', $filial->telefone);
        $this->assertSame('MT', $filial->estado);
    }

    public function test_nao_permite_uma_segunda_sede(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $this->sede();

        $this->actingAs($admin)->post(route('congregacoes.store'), [
            'nome' => 'Outra Sede',
            'tipo' => TipoCongregacao::Sede->value,
        ])->assertSessionHasErrors('tipo');

        $this->assertSame(1, Congregacao::where('tipo', TipoCongregacao::Sede)->count());
    }

    public function test_sede_pode_ser_editada_sem_conflitar_consigo_mesma(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = $this->sede();

        $this->actingAs($admin)->put(route('congregacoes.update', $sede), [
            'nome' => 'IBPaz Sede Central',
            'tipo' => TipoCongregacao::Sede->value,
            'ativa' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('IBPaz Sede Central', $sede->fresh()->nome);
    }

    public function test_filial_pode_ser_promovida_a_sede_apos_a_sede_virar_filial(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = $this->sede();
        $filial = Congregacao::create([
            'nome' => 'Filial A',
            'tipo' => TipoCongregacao::Filial,
            'ativa' => true,
        ]);

        // Enquanto a sede existir, promover a filial e recusado.
        $this->actingAs($admin)->put(route('congregacoes.update', $filial), [
            'nome' => 'Filial A',
            'tipo' => TipoCongregacao::Sede->value,
            'ativa' => true,
        ])->assertSessionHasErrors('tipo');

        // Rebaixando a sede, a promocao passa.
        $sede->update(['tipo' => TipoCongregacao::Filial]);

        $this->actingAs($admin)->put(route('congregacoes.update', $filial), [
            'nome' => 'Filial A',
            'tipo' => TipoCongregacao::Sede->value,
            'ativa' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertTrue($filial->fresh()->ehSede());
    }

    public function test_sede_nao_pode_ser_excluida(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = $this->sede();

        $this->actingAs($admin)
            ->delete(route('congregacoes.destroy', $sede))
            ->assertRedirect();

        $this->assertNotSoftDeleted($sede);
    }

    public function test_congregacao_com_vinculos_e_inativada_e_nao_excluida(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $filial = Congregacao::create([
            'nome' => 'Filial com gente',
            'tipo' => TipoCongregacao::Filial,
            'ativa' => true,
        ]);
        User::factory()->create(['congregacao_id' => $filial->id]);

        $this->actingAs($admin)
            ->delete(route('congregacoes.destroy', $filial))
            ->assertRedirect();

        $this->assertNotSoftDeleted($filial);
        $this->assertFalse($filial->fresh()->ativa);
    }

    public function test_congregacao_com_setor_e_inativada_e_nao_excluida(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $filial = Congregacao::create([
            'nome' => 'Filial com setor',
            'tipo' => TipoCongregacao::Filial,
            'ativa' => true,
        ]);
        Setor::create(['congregacao_id' => $filial->id, 'nome' => 'Templo', 'ativo' => true]);

        $this->actingAs($admin)
            ->delete(route('congregacoes.destroy', $filial))
            ->assertRedirect();

        $this->assertNotSoftDeleted($filial);
        $this->assertFalse($filial->fresh()->ativa);
    }

    public function test_congregacao_com_evento_e_inativada_e_nao_excluida(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $filial = Congregacao::create([
            'nome' => 'Filial com evento',
            'tipo' => TipoCongregacao::Filial,
            'ativa' => true,
        ]);
        Evento::create([
            'congregacao_id' => $filial->id,
            'nome' => 'Retiro',
            'data_inicio' => '2026-12-01',
            'data_fim' => '2026-12-02',
        ]);

        $this->actingAs($admin)
            ->delete(route('congregacoes.destroy', $filial))
            ->assertRedirect();

        $this->assertNotSoftDeleted($filial);
        $this->assertFalse($filial->fresh()->ativa);
    }

    public function test_toda_tabela_com_congregacao_entra_em_tem_vinculos(): void
    {
        $tabelas = collect(Schema::getTableListing(schemaQualified: false))
            ->filter(fn (string $tabela): bool => Schema::hasColumn($tabela, 'congregacao_id'))
            ->values();

        $cobertas = array_map(
            fn (string $modelo): string => (new $modelo)->getTable(),
            Congregacao::VINCULOS,
        );

        $this->assertNotEmpty($tabelas);
        $this->assertEqualsCanonicalizing($tabelas->all(), $cobertas);
    }

    public function test_congregacao_sem_vinculos_e_excluida(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $filial = Congregacao::create([
            'nome' => 'Filial vazia',
            'tipo' => TipoCongregacao::Filial,
            'ativa' => true,
        ]);

        $this->actingAs($admin)
            ->delete(route('congregacoes.destroy', $filial))
            ->assertRedirect();

        $this->assertSoftDeleted($filial);
    }

    public function test_cep_invalido_e_recusado(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->post(route('congregacoes.store'), [
            'nome' => 'Filial',
            'tipo' => TipoCongregacao::Filial->value,
            'cep' => '123',
        ])->assertSessionHasErrors('cep');
    }

    public function test_usuario_pode_ser_vinculado_a_congregacao(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $filial = Congregacao::create([
            'nome' => 'Filial B',
            'tipo' => TipoCongregacao::Filial,
            'ativa' => true,
        ]);

        $this->actingAs($admin)->post(route('usuarios.store'), [
            'name' => 'Líder da filial',
            'email' => 'lider@ibpaz.test',
            'password' => 'Senha@2026',
            'password_confirmation' => 'Senha@2026',
            'papel' => Permissoes::PAPEL_SECRETARIA,
            'congregacao_id' => $filial->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $criado = User::firstWhere('email', 'lider@ibpaz.test');

        $this->assertSame($filial->id, $criado->congregacao_id);
        $this->assertFalse($criado->veTodasCongregacoes());
    }

    public function test_congregacao_inexistente_e_recusada_no_usuario(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->post(route('usuarios.store'), [
            'name' => 'Sem casa',
            'email' => 'semcasa@ibpaz.test',
            'password' => 'Senha@2026',
            'password_confirmation' => 'Senha@2026',
            'papel' => Permissoes::PAPEL_SECRETARIA,
            'congregacao_id' => 9999,
        ])->assertSessionHasErrors('congregacao_id');
    }

    public function test_alteracao_entra_no_activity_log(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = $this->sede();

        $this->actingAs($admin)->put(route('congregacoes.update', $sede), [
            'nome' => 'IBPaz Sede Renomeada',
            'tipo' => TipoCongregacao::Sede->value,
            'ativa' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'congregacao',
            'subject_id' => $sede->id,
        ]);
    }
}
