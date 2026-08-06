<?php

namespace Tests\Feature\Dashboard;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Models\ChamadoManutencao;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\User;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

/**
 * Dashboard — indicadores, recorte por congregacao e portas de permissao.
 *
 * O que importa aqui nao e o desenho da tela e sim que cada bloco so chega ao
 * usuario que pode ve-lo, e que os numeros respeitem o recorte da congregacao.
 */
class PainelDaIgrejaTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_pastor_ve_todos_os_blocos_do_dashboard(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();

        Membro::factory()->count(3)->create(['congregacao_id' => $sede->id]);
        ChamadoManutencao::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($pastor)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->component('Dashboard')
                ->where('membros.ativos', 3)
                ->has('crescimento.rotulos', 12)
                ->has('formas_entrada')
                ->has('departamentos')
                ->has('eventos_financeiro')
                ->has('batismo')
                ->has('manutencao')
                ->has('aniversariantes')
                ->has('proximas_programacoes')
                ->has('ultimos_chamados')
            );
    }

    public function test_blocos_sem_permissao_chegam_nulos(): void
    {
        // Lider de departamento le membros e departamentos; manutencao, nao.
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);
        $sede = Congregacao::factory()->sede()->create();

        ChamadoManutencao::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($lider)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->has('membros')
                ->has('departamentos')
                ->where('manutencao', null)
                ->where('ultimos_chamados', null)
                ->where('batismo', null)
                ->where('proximas_programacoes', null)
            );
    }

    public function test_usuario_sem_papel_nao_recebe_nenhum_bloco(): void
    {
        $this->semearPermissoes();
        // `ativo` vem do default do banco — sem o `fresh()` o middleware
        // `usuario.ativo` derruba a sessao antes de montar o painel.
        $usuario = User::factory()->create()->fresh();

        $this->actingAs($usuario)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->where('membros', null)
                ->where('crescimento', null)
                ->where('batismo', null)
                ->where('manutencao', null)
                ->has('saudacao')
            );
    }

    public function test_indicadores_respeitam_a_congregacao_do_usuario(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();

        Membro::factory()->count(4)->create(['congregacao_id' => $sede->id]);
        Membro::factory()->count(2)->create(['congregacao_id' => $filial->id]);

        $lider = $this->usuarioComPapel(
            Permissoes::PAPEL_LIDER_DEPARTAMENTO,
            ['congregacao_id' => $filial->id],
        );

        $this->actingAs($lider)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina->where('membros.ativos', 2));
    }

    public function test_filtro_de_congregacao_e_ignorado_para_quem_tem_vinculo(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();

        Membro::factory()->count(5)->create(['congregacao_id' => $sede->id]);
        Membro::factory()->count(1)->create(['congregacao_id' => $filial->id]);

        $lider = $this->usuarioComPapel(
            Permissoes::PAPEL_LIDER_DEPARTAMENTO,
            ['congregacao_id' => $filial->id],
        );

        // Mesmo pedindo a sede na querystring, o recorte continua sendo o dele.
        $this->actingAs($lider)
            ->get(route('dashboard', ['congregacao_id' => $sede->id]))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->where('membros.ativos', 1)
                ->where('filtros.congregacao_id', '')
            );
    }

    public function test_pastor_pode_filtrar_por_congregacao(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();

        Membro::factory()->count(5)->create(['congregacao_id' => $sede->id]);
        Membro::factory()->count(1)->create(['congregacao_id' => $filial->id]);

        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $this->actingAs($pastor)
            ->get(route('dashboard', ['congregacao_id' => $filial->id]))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->where('membros.ativos', 1)
                ->where('filtros.congregacao_id', (string) $filial->id)
            );
    }

    public function test_membros_inativos_nao_entram_no_indicador_de_ativos(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();

        Membro::factory()->count(2)->create(['congregacao_id' => $sede->id]);
        Membro::factory()
            ->comStatus(StatusMembro::Transferido)
            ->create(['congregacao_id' => $sede->id]);

        $this->actingAs($pastor)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina->where('membros.ativos', 2));
    }

    public function test_batizados_no_ano_conta_somente_o_ano_corrente(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();

        Membro::factory()->create([
            'congregacao_id' => $sede->id,
            'forma_entrada' => FormaEntrada::Batismo,
            'batismo_data' => now()->subDays(10),
        ]);

        Membro::factory()->create([
            'congregacao_id' => $sede->id,
            'forma_entrada' => FormaEntrada::Batismo,
            'batismo_data' => now()->subYears(2),
        ]);

        $this->actingAs($pastor)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina->where('membros.batizados_no_ano', 1));
    }

    public function test_aniversariantes_do_mes_aparecem_na_lista(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();

        Membro::factory()->create([
            'congregacao_id' => $sede->id,
            'nome' => 'Ester Ferreira',
            'data_nascimento' => now()->subYears(30)->startOfMonth(),
        ]);

        Membro::factory()->create([
            'congregacao_id' => $sede->id,
            'nome' => 'Josias Lima',
            'data_nascimento' => now()->subYears(30)->addMonths(2)->startOfMonth(),
        ]);

        $this->actingAs($pastor)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->has('aniversariantes', 1)
                ->where('aniversariantes.0.nome', 'Ester Ferreira')
            );
    }

    public function test_visitante_nao_autenticado_vai_para_o_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }
}
