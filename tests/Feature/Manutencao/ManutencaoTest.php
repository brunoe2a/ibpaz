<?php

namespace Tests\Feature\Manutencao;

use App\Enums\PrioridadeChamado;
use App\Enums\StatusChamado;
use App\Models\ChamadoManutencao;
use App\Models\Congregacao;
use App\Models\Setor;
use App\Support\Permissoes;
use Database\Seeders\CongregacaoSeeder;
use Database\Seeders\SetorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class ManutencaoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_seeder_cria_os_14_setores_e_e_idempotente(): void
    {
        $this->seed(CongregacaoSeeder::class);
        $this->seed(SetorSeeder::class);
        $this->seed(SetorSeeder::class);

        $this->assertSame(14, Setor::count());
        $this->assertNotNull(Setor::firstWhere('nome', 'Templo Principal'));
        $this->assertNotNull(Setor::firstWhere('nome', 'Quadra e Estacionamento'));
    }

    public function test_pastor_abre_chamado_com_linha_do_tempo(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $setor = Setor::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($pastor)->post(route('manutencao.store'), [
            'congregacao_id' => $sede->id,
            'setor_id' => $setor->id,
            'titulo' => 'Vazamento no banheiro',
            'prioridade' => PrioridadeChamado::Alta->value,
            'data_abertura' => now()->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $chamado = ChamadoManutencao::firstWhere('titulo', 'Vazamento no banheiro');

        $this->assertNotNull($chamado);
        $this->assertSame(StatusChamado::Aberto, $chamado->status);
        $this->assertSame($pastor->id, $chamado->aberto_por);

        // A linha do tempo começa na abertura.
        $this->assertDatabaseHas('chamado_movimentos', [
            'chamado_manutencao_id' => $chamado->id,
            'status_anterior' => null,
            'status_novo' => StatusChamado::Aberto->value,
        ]);
    }

    public function test_fluxo_completo_do_chamado(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $chamado = ChamadoManutencao::factory()->create();

        $this->actingAs($pastor)->post(route('manutencao.mover', $chamado), [
            'status' => StatusChamado::EmAndamento->value,
        ])->assertRedirect();

        $this->assertSame(StatusChamado::EmAndamento, $chamado->fresh()->status);

        $this->actingAs($pastor)->post(route('manutencao.mover', $chamado), [
            'status' => StatusChamado::Concluido->value,
            'data_conclusao' => now()->toDateString(),
            'observacao' => 'Trocado o registro.',
            'custo' => 180.50,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $chamado->refresh();

        $this->assertSame(StatusChamado::Concluido, $chamado->status);
        $this->assertNotNull($chamado->data_conclusao);
        $this->assertSame('180.50', $chamado->custo);
        $this->assertSame('Trocado o registro.', $chamado->observacoes_conclusao);
        // Duas transições = duas linhas. (A linha de abertura só existe quando o
        // chamado nasce pelo controller; aqui ele veio da factory.)
        $this->assertSame(2, $chamado->movimentos()->count());
    }

    public function test_concluir_sem_data_e_recusado(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $chamado = ChamadoManutencao::factory()->create();

        $this->actingAs($pastor)->post(route('manutencao.mover', $chamado), [
            'status' => StatusChamado::Concluido->value,
        ])->assertSessionHasErrors('data_conclusao');
    }

    public function test_cancelar_sem_motivo_e_recusado(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $chamado = ChamadoManutencao::factory()->create();

        $this->actingAs($pastor)->post(route('manutencao.mover', $chamado), [
            'status' => StatusChamado::Cancelado->value,
        ])->assertSessionHasErrors('observacao');
    }

    public function test_transicao_de_status_invalida_e_barrada(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $chamado = ChamadoManutencao::factory()->concluido()->create();

        // Concluído só volta para "aberto" — não pula direto para "em andamento".
        $this->actingAs($pastor)->post(route('manutencao.mover', $chamado), [
            'status' => StatusChamado::EmAndamento->value,
        ])->assertRedirect();

        $this->assertSame(StatusChamado::Concluido, $chamado->fresh()->status);
    }

    public function test_reabrir_limpa_a_conclusao(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $chamado = ChamadoManutencao::factory()->concluido()->create();

        $this->actingAs($pastor)->post(route('manutencao.mover', $chamado), [
            'status' => StatusChamado::Aberto->value,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $chamado->refresh();

        // Manter a data faria o relatório contar como concluído algo que voltou
        // para a fila.
        $this->assertSame(StatusChamado::Aberto, $chamado->status);
        $this->assertNull($chamado->data_conclusao);
        $this->assertNull($chamado->observacoes_conclusao);
    }

    public function test_conclusao_no_futuro_e_recusada(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $chamado = ChamadoManutencao::factory()->create();

        $this->actingAs($pastor)->post(route('manutencao.mover', $chamado), [
            'status' => StatusChamado::Concluido->value,
            'data_conclusao' => now()->addWeek()->toDateString(),
        ])->assertSessionHasErrors('data_conclusao');
    }

    public function test_fila_ordena_por_prioridade(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        $setor = Setor::factory()->create(['congregacao_id' => $sede->id]);

        $comum = ['congregacao_id' => $sede->id, 'setor_id' => $setor->id];

        ChamadoManutencao::factory()
            ->comPrioridade(PrioridadeChamado::Baixa)
            ->create([...$comum, 'titulo' => 'Pode esperar']);
        ChamadoManutencao::factory()
            ->comPrioridade(PrioridadeChamado::Urgente)
            ->create([...$comum, 'titulo' => 'Agora']);

        $this->actingAs($admin)
            ->get(route('manutencao.index'))
            ->assertOk()
            ->assertInertia(
                fn ($pagina) => $pagina
                    ->component('Manutencao/Index')
                    ->where('chamados.data.0.titulo', 'Agora')
            );
    }

    public function test_fotos_sao_guardadas_com_nome_aleatorio(): void
    {
        Storage::fake('local');

        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $setor = Setor::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($pastor)->post(route('manutencao.store'), [
            'congregacao_id' => $sede->id,
            'setor_id' => $setor->id,
            'titulo' => 'Com foto',
            'prioridade' => PrioridadeChamado::Media->value,
            'data_abertura' => now()->toDateString(),
            'fotos' => [UploadedFile::fake()->image('parede-quebrada.jpg')],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $chamado = ChamadoManutencao::firstWhere('titulo', 'Com foto');
        $anexo = $chamado->anexos()->first();

        $this->assertNotNull($anexo);
        $this->assertSame('antes', $anexo->momento);
        $this->assertSame('parede-quebrada.jpg', $anexo->nome_original);
        $this->assertStringStartsWith('ibpaz/manutencao/', $anexo->caminho);
        $this->assertStringNotContainsString('parede-quebrada', $anexo->caminho);
    }

    public function test_setor_com_chamados_e_inativado_e_nao_excluido(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        $setor = Setor::factory()->create(['congregacao_id' => $sede->id]);
        ChamadoManutencao::factory()->create([
            'congregacao_id' => $sede->id,
            'setor_id' => $setor->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('manutencao.setores.destroy', $setor))
            ->assertRedirect();

        $this->assertNotSoftDeleted($setor);
        $this->assertFalse($setor->fresh()->ativo);
    }

    public function test_relatorio_por_setor_soma_custos(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        $setor = Setor::factory()->create([
            'congregacao_id' => $sede->id,
            'nome' => 'Cozinha',
        ]);

        ChamadoManutencao::factory()->concluido(100.00)->create([
            'congregacao_id' => $sede->id,
            'setor_id' => $setor->id,
        ]);
        ChamadoManutencao::factory()->concluido(250.50)->create([
            'congregacao_id' => $sede->id,
            'setor_id' => $setor->id,
        ]);

        $this->actingAs($admin)
            ->get(route('manutencao.index'))
            ->assertOk()
            ->assertInertia(
                fn ($pagina) => $pagina
                    ->component('Manutencao/Index')
                    ->has('relatorio_por_setor', 1)
                    ->where('relatorio_por_setor.0.setor_nome', 'Cozinha')
                    ->where('relatorio_por_setor.0.total', 2)
                    ->where('relatorio_por_setor.0.custo_total', 350.5)
            );
    }

    public function test_exportacao_respeita_os_filtros(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        ChamadoManutencao::factory()->create();

        $this->actingAs($admin)
            ->get(route('manutencao.exportar', ['status' => StatusChamado::Aberto->value]))
            ->assertOk()
            ->assertDownload('chamados-manutencao.xlsx');
    }

    public function test_usuario_de_outra_congregacao_nao_abre_o_chamado(): void
    {
        $filialA = Congregacao::factory()->create();
        $chamadoDeOutra = ChamadoManutencao::factory()->create();

        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $filialA->id],
        );

        $this->actingAs($secretaria)
            ->get(route('manutencao.show', $chamadoDeOutra))
            ->assertForbidden();
    }

    public function test_secretaria_visualiza_mas_nao_abre_chamado(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $setor = Setor::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)->get(route('manutencao.index'))->assertOk();

        $this->actingAs($secretaria)->post(route('manutencao.store'), [
            'congregacao_id' => $sede->id,
            'setor_id' => $setor->id,
            'titulo' => 'Tentativa',
            'prioridade' => PrioridadeChamado::Media->value,
            'data_abertura' => now()->toDateString(),
        ])->assertForbidden();
    }

    public function test_edicao_de_setor_renomeia_e_inativa(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $setor = Setor::factory()->create(['nome' => 'Salão']);

        $this->actingAs($pastor)->put(route('manutencao.setores.update', $setor), ['nome' => 'Salão social', 'ativo' => false])
            ->assertRedirect()->assertSessionHasNoErrors();

        $setor->refresh();
        $this->assertSame('Salão social', $setor->nome);
        $this->assertFalse($setor->ativo);
    }

    public function test_edicao_do_chamado_muda_titulo_e_prioridade(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $setor = Setor::factory()->create(['congregacao_id' => $sede->id]);
        $chamado = ChamadoManutencao::factory()->create(['congregacao_id' => $sede->id, 'setor_id' => $setor->id]);

        $this->actingAs($pastor)->put(route('manutencao.update', $chamado), [
            'congregacao_id' => $chamado->congregacao_id, 'setor_id' => $chamado->setor_id, 'titulo' => 'Goteira no telhado',
            'prioridade' => PrioridadeChamado::Alta->value, 'data_abertura' => now()->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $chamado->refresh();
        $this->assertSame('Goteira no telhado', $chamado->titulo);
        $this->assertSame(PrioridadeChamado::Alta, $chamado->prioridade);
    }

    public function test_ficha_do_chamado_entrega_o_que_o_formulario_de_edicao_precisa(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $chamado = ChamadoManutencao::factory()->create();

        $this->actingAs($pastor)->get(route('manutencao.show', $chamado))->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->where('chamado.setor_id', $chamado->setor_id)
                ->where('chamado.prioridade', $chamado->prioridade->value)
                ->has('responsaveis')->has('opcoes.prioridades'));
    }
}
