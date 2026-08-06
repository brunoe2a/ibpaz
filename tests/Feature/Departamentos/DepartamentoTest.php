<?php

namespace Tests\Feature\Departamentos;

use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\Membro;
use App\Support\Permissoes;
use Database\Seeders\CongregacaoSeeder;
use Database\Seeders\DepartamentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class DepartamentoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_seeder_cria_os_21_departamentos_com_lideranca(): void
    {
        $this->seed(CongregacaoSeeder::class);
        $this->seed(DepartamentoSeeder::class);

        $this->assertSame(21, Departamento::count());

        $louvor = Departamento::firstWhere('nome', 'Louvor');
        $this->assertNotNull($louvor);
        $this->assertSame('Dubone', $louvor->lideres()->first()->lider_nome_livre);

        // Departamento com dois líderes.
        $jovens = Departamento::firstWhere('nome', 'Atitude Jovens');
        $this->assertSame(2, $jovens->lideres()->count());
    }

    public function test_seeder_e_idempotente(): void
    {
        $this->seed(CongregacaoSeeder::class);
        $this->seed(DepartamentoSeeder::class);
        $this->seed(DepartamentoSeeder::class);

        $this->assertSame(21, Departamento::count());
        $this->assertSame(
            1,
            Departamento::firstWhere('nome', 'Louvor')->lideres()->count(),
        );
    }

    public function test_membro_participa_de_varios_departamentos(): void
    {
        // Gerenciar participantes exige `departamentos.editar` — a secretaria
        // só visualiza departamentos.
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);

        $louvor = Departamento::factory()->create(['congregacao_id' => $sede->id]);
        $ebd = Departamento::factory()->create(['congregacao_id' => $sede->id]);

        foreach ([$louvor, $ebd] as $departamento) {
            $this->actingAs($pastor)->post(
                route('departamentos.participantes.store', $departamento),
                ['membro_id' => $membro->id, 'data_entrada' => now()->toDateString()],
            )->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->assertSame(2, $membro->participacoesEmDepartamentos()->count());
    }

    public function test_nao_permite_participante_duplicado_no_mesmo_departamento(): void
    {
        // Gerenciar participantes exige `departamentos.editar` — a secretaria
        // só visualiza departamentos.
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $departamento = Departamento::factory()->create(['congregacao_id' => $sede->id]);

        $dados = ['membro_id' => $membro->id, 'data_entrada' => now()->toDateString()];
        $rota = route('departamentos.participantes.store', $departamento);

        $this->actingAs($pastor)->post($rota, $dados);
        $this->actingAs($pastor)->post($rota, $dados);

        $this->assertSame(1, $departamento->participantes()->count());
    }

    public function test_saida_preenche_data_e_preserva_o_vinculo(): void
    {
        // Gerenciar participantes exige `departamentos.editar` — a secretaria
        // só visualiza departamentos.
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $departamento = Departamento::factory()->create(['congregacao_id' => $sede->id]);

        $participante = $departamento->participantes()->create([
            'membro_id' => $membro->id,
            'data_entrada' => now()->subYear()->toDateString(),
        ]);

        $this->actingAs($pastor)->post(
            route('departamentos.participantes.saida', [
                'departamento' => $departamento,
                'participante' => $participante,
            ]),
            ['data_saida' => now()->toDateString()],
        )->assertRedirect()->assertSessionHasNoErrors();

        $participante->refresh();

        // O vínculo continua existindo — só ganhou uma data de saída.
        $this->assertNotNull($participante->data_saida);
        $this->assertFalse($participante->estaAtivo());
        $this->assertSame(1, $departamento->participantes()->count());
        $this->assertSame(0, $departamento->participantesAtivos()->count());
    }

    public function test_saida_anterior_a_entrada_e_recusada(): void
    {
        // Gerenciar participantes exige `departamentos.editar` — a secretaria
        // só visualiza departamentos.
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $departamento = Departamento::factory()->create(['congregacao_id' => $sede->id]);

        $participante = $departamento->participantes()->create([
            'membro_id' => $membro->id,
            'data_entrada' => now()->subMonth()->toDateString(),
        ]);

        $this->actingAs($pastor)->post(
            route('departamentos.participantes.saida', [
                'departamento' => $departamento,
                'participante' => $participante,
            ]),
            ['data_saida' => now()->subYear()->toDateString()],
        )->assertSessionHasErrors('data_saida');
    }

    public function test_departamento_com_historico_e_inativado_e_nao_excluido(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $departamento = Departamento::factory()->create(['congregacao_id' => $sede->id]);

        $departamento->participantes()->create([
            'membro_id' => $membro->id,
            'data_entrada' => now()->toDateString(),
            'data_saida' => now()->toDateString(),
        ]);

        $this->actingAs($admin)
            ->delete(route('departamentos.destroy', $departamento))
            ->assertRedirect();

        $this->assertNotSoftDeleted($departamento);
        $this->assertFalse($departamento->fresh()->ativo);
    }

    public function test_departamento_sem_historico_e_excluido(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $departamento = Departamento::factory()->create();

        $this->actingAs($admin)
            ->delete(route('departamentos.destroy', $departamento))
            ->assertRedirect(route('departamentos.index'));

        $this->assertSoftDeleted($departamento);
    }

    public function test_lider_gerencia_apenas_o_proprio_departamento(): void
    {
        $sede = Congregacao::factory()->sede()->create();

        // O vínculo usuário → membro é pelo e-mail.
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO, [
            'email' => 'lider@ibpaz.test',
        ]);
        $membroLider = Membro::factory()->create([
            'congregacao_id' => $sede->id,
            'email' => 'lider@ibpaz.test',
        ]);

        $meuDepartamento = Departamento::factory()->create(['congregacao_id' => $sede->id]);
        $meuDepartamento->lideres()->create(['membro_id' => $membroLider->id]);

        $outroDepartamento = Departamento::factory()->create(['congregacao_id' => $sede->id]);

        $novoParticipante = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $dados = [
            'membro_id' => $novoParticipante->id,
            'data_entrada' => now()->toDateString(),
        ];

        // No próprio departamento: pode.
        $this->actingAs($lider)->post(
            route('departamentos.participantes.store', $meuDepartamento),
            $dados,
        )->assertRedirect()->assertSessionHasNoErrors();

        // No departamento de outro: 403.
        $this->actingAs($lider)->post(
            route('departamentos.participantes.store', $outroDepartamento),
            $dados,
        )->assertForbidden();
    }

    public function test_lider_visualiza_todos_os_departamentos(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);
        Departamento::factory()->create();

        $this->actingAs($lider)->get(route('departamentos.index'))->assertOk();
    }

    public function test_usuario_de_outra_congregacao_nao_abre_o_departamento(): void
    {
        $filialA = Congregacao::factory()->create();
        $departamentoDeOutra = Departamento::factory()->create();

        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $filialA->id],
        );

        $this->actingAs($secretaria)
            ->get(route('departamentos.show', $departamentoDeOutra))
            ->assertForbidden();
    }

    public function test_estatistica_de_membros_sem_departamento(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        $departamento = Departamento::factory()->create(['congregacao_id' => $sede->id]);

        $comDepartamento = Membro::factory()->create(['congregacao_id' => $sede->id]);
        Membro::factory()->count(2)->create(['congregacao_id' => $sede->id]);

        $departamento->participantes()->create([
            'membro_id' => $comDepartamento->id,
            'data_entrada' => now()->toDateString(),
        ]);

        $this->actingAs($admin)
            ->get(route('departamentos.index'))
            ->assertOk()
            ->assertInertia(
                fn ($pagina) => $pagina
                    ->component('Departamentos/Index')
                    ->where('estatisticas.participantes_distintos', 1)
                    ->where('estatisticas.membros_sem_departamento', 2)
            );
    }

    public function test_exportacao_de_participantes_baixa_planilha(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $departamento = Departamento::factory()->create([
            'congregacao_id' => $sede->id,
            'nome' => 'Louvor',
        ]);
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $departamento->participantes()->create([
            'membro_id' => $membro->id,
            'data_entrada' => now()->toDateString(),
        ]);

        $this->actingAs($secretaria)
            ->get(route('departamentos.exportar', $departamento))
            ->assertOk()
            ->assertDownload('participantes-louvor.xlsx');
    }

    public function test_perfil_do_membro_mostra_os_departamentos(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $departamento = Departamento::factory()->create([
            'congregacao_id' => $sede->id,
            'nome' => 'Coral',
        ]);
        $departamento->participantes()->create([
            'membro_id' => $membro->id,
            'data_entrada' => now()->toDateString(),
            'funcao' => 'Soprano',
        ]);

        $this->actingAs($secretaria)
            ->get(route('membros.show', $membro))
            ->assertOk()
            ->assertInertia(
                fn ($pagina) => $pagina
                    ->component('Membros/Show')
                    ->has('departamentos', 1)
                    ->where('departamentos.0.nome', 'Coral')
                    ->where('departamentos.0.funcao', 'Soprano')
                    ->where('departamentos.0.ativo', true)
            );
    }
}
