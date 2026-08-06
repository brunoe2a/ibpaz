<?php

namespace Tests\Feature\Eventos;

use App\Enums\StatusInscricao;
use App\Enums\TipoProgramacao;
use App\Models\Congregacao;
use App\Models\Evento;
use App\Models\Membro;
use App\Models\Programacao;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class CalendarioEEventosTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    // ---------------------------------------------------------- Calendário

    public function test_secretaria_cria_programacao(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('calendario.store'), [
            'congregacao_id' => $sede->id,
            'titulo' => 'Culto de Ação de Graças',
            'tipo' => TipoProgramacao::Culto->value,
            'data_programacao' => '2026-11-26',
            'hora_inicio' => '19:30',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $programacao = Programacao::firstWhere('titulo', 'Culto de Ação de Graças');

        $this->assertNotNull($programacao);
        $this->assertSame('2026-11-26', $programacao->data_inicio->format('Y-m-d'));
    }

    public function test_programacao_que_atravessa_o_periodo_aparece(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        // Retiro de 28/12/2026 a 03/01/2027 — pertence aos dois anos.
        Programacao::factory()->create([
            'congregacao_id' => $sede->id,
            'titulo' => 'Retiro de virada',
            'data_inicio' => '2026-12-28',
            'data_fim' => '2027-01-03',
        ]);

        $this->actingAs($secretaria)
            ->get(route('calendario.index', ['ano' => 2027]))
            ->assertOk()
            ->assertInertia(
                fn ($pagina) => $pagina
                    ->component('Calendario/Index')
                    ->has('programacoes', 1)
                    ->where('programacoes.0.titulo', 'Retiro de virada')
            );
    }

    public function test_visao_mensal_filtra_pelo_mes(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        Programacao::factory()->em('2026-03-10')->create([
            'congregacao_id' => $sede->id,
            'titulo' => 'De março',
        ]);
        Programacao::factory()->em('2026-04-10')->create([
            'congregacao_id' => $sede->id,
            'titulo' => 'De abril',
        ]);

        $this->actingAs($secretaria)
            ->get(route('calendario.index', ['visao' => 'mes', 'ano' => 2026, 'mes' => 3]))
            ->assertOk()
            ->assertInertia(
                fn ($pagina) => $pagina
                    ->has('programacoes', 1)
                    ->where('programacoes.0.titulo', 'De março')
            );
    }

    public function test_programacao_de_evento_aparece_no_calendario(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->create([
            'congregacao_id' => $sede->id,
            'nome' => 'Congresso de Jovens',
        ]);

        Programacao::factory()->em(now()->toDateString())->create([
            'congregacao_id' => $sede->id,
            'titulo' => 'Abertura do congresso',
            'evento_id' => $evento->id,
            'tipo' => TipoProgramacao::Evento,
        ]);

        $this->actingAs($secretaria)
            ->get(route('calendario.index', ['ano' => now()->year]))
            ->assertOk()
            ->assertInertia(
                fn ($pagina) => $pagina
                    ->where('programacoes.0.evento_nome', 'Congresso de Jovens')
                    ->where('estatisticas.ligadas_a_evento', 1)
            );
    }

    public function test_pdf_da_programacao_anual(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        Programacao::factory()->em(now()->toDateString())->create([
            'congregacao_id' => $sede->id,
            'titulo' => 'Culto da Família',
        ]);

        $resposta = $this->actingAs($secretaria)
            ->get(route('calendario.pdf', ['ano' => now()->year]))
            ->assertOk();

        $this->assertSame('application/pdf', $resposta->headers->get('content-type'));

        $html = view('pdf.programacao-anual', [
            'programacoes' => Programacao::with(['departamento', 'congregacao'])->get(),
            'ano' => now()->year,
            'congregacaoNome' => 'IBPaz Sede',
        ])->render();

        $this->assertStringContainsString('Programação Anual', $html);
        $this->assertStringContainsString('Culto da Família', $html);
    }

    public function test_cor_padrao_vem_do_tipo(): void
    {
        $programacao = Programacao::factory()->doTipo(TipoProgramacao::Ensaio)->create();

        $this->assertSame(TipoProgramacao::Ensaio->cor(), $programacao->corDoCalendario());

        $programacao->update(['cor' => '#123456']);

        $this->assertSame('#123456', $programacao->fresh()->corDoCalendario());
    }

    // ------------------------------------------------------------- Eventos

    public function test_evento_com_termino_antes_do_inicio_e_recusado(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('eventos.store'), [
            'congregacao_id' => $sede->id,
            'nome' => 'Evento impossível',
            'data_inicio' => '2026-10-10',
            'data_fim' => '2026-10-01',
            'status' => 'planejamento',
            'valor_inscricao' => 0,
        ])->assertSessionHasErrors('data_fim');
    }

    public function test_datas_do_evento_cobrem_todos_os_dias(): void
    {
        $evento = Evento::factory()->create([
            'data_inicio' => '2026-05-01',
            'data_fim' => '2026-05-03',
        ]);

        $this->assertSame(['2026-05-01', '2026-05-02', '2026-05-03'], $evento->datasDoEvento());
        $this->assertSame(3, $evento->dias());
    }

    public function test_lista_de_presenca_e_gerada_das_inscricoes_confirmadas(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->create(['congregacao_id' => $sede->id]);

        $evento->inscricoes()->create([
            'nome_visitante' => 'Confirmado',
            'data_inscricao' => now()->toDateString(),
            'status' => StatusInscricao::Confirmada,
        ]);
        $evento->inscricoes()->create([
            'nome_visitante' => 'Só pendente',
            'data_inscricao' => now()->toDateString(),
            'status' => StatusInscricao::Pendente,
        ]);

        $this->actingAs($secretaria)->post(route('eventos.presencas.gerar', $evento), [
            'data_presenca' => $evento->data_inicio->format('Y-m-d'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Só a confirmada entra na lista.
        $this->assertSame(1, $evento->presencas()->count());
        $this->assertSame('Confirmado', $evento->presencas()->first()->nome());
    }

    public function test_gerar_lista_duas_vezes_nao_duplica(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->create(['congregacao_id' => $sede->id]);

        $evento->inscricoes()->create([
            'nome_visitante' => 'Confirmado',
            'data_inscricao' => now()->toDateString(),
            'status' => StatusInscricao::Confirmada,
        ]);

        $rota = route('eventos.presencas.gerar', $evento);
        $dados = ['data_presenca' => $evento->data_inicio->format('Y-m-d')];

        $this->actingAs($secretaria)->post($rota, $dados);
        $this->actingAs($secretaria)->post($rota, $dados);

        $this->assertSame(1, $evento->presencas()->count());
    }

    public function test_chamada_marca_presenca(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->create(['congregacao_id' => $sede->id]);

        $presenca = $evento->presencas()->create([
            'nome_avulso' => 'Quem apareceu',
            'data' => $evento->data_inicio->format('Y-m-d'),
            'presente' => false,
        ]);

        $this->actingAs($secretaria)->post(route('eventos.presencas.registrar', $evento), [
            'presencas' => [$presenca->id => true],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertTrue($presenca->fresh()->presente);
    }

    public function test_equipe_de_area_com_membros(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->create(['congregacao_id' => $sede->id]);
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)->post(route('eventos.equipes.store', $evento), [
            'area' => 'Decoração',
            'observacoes' => 'Trazer as flores no sábado.',
            'membros' => [$membro->id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $equipe = $evento->equipes()->first();

        $this->assertSame('Decoração', $equipe->area);
        $this->assertSame(1, $equipe->membros()->count());
    }

    public function test_pdfs_e_excel_do_evento(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->pago(25)->create([
            'congregacao_id' => $sede->id,
            'nome' => 'Retiro de Casais',
        ]);

        $inscricao = $evento->inscricoes()->create([
            'nome_visitante' => 'Casal Feliz',
            'data_inscricao' => now()->toDateString(),
            'valor_pago' => 25,
            'status' => StatusInscricao::Confirmada,
        ]);

        $this->actingAs($secretaria)
            ->get(route('eventos.inscricoes.ficha', ['evento' => $evento, 'inscricao' => $inscricao]))
            ->assertOk();

        $this->actingAs($secretaria)
            ->get(route('eventos.presencas.pdf', $evento))
            ->assertOk();

        $this->actingAs($secretaria)
            ->get(route('eventos.financeiro.pdf', $evento))
            ->assertOk();

        $this->actingAs($secretaria)
            ->get(route('eventos.inscritos.exportar', $evento))
            ->assertOk()
            ->assertDownload('inscritos-retiro-de-casais.xlsx');
    }

    public function test_usuario_de_outra_congregacao_nao_abre_o_evento(): void
    {
        $filialA = Congregacao::factory()->create();
        $eventoDeOutra = Evento::factory()->create();

        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $filialA->id],
        );

        $this->actingAs($secretaria)
            ->get(route('eventos.show', $eventoDeOutra))
            ->assertForbidden();
    }

    public function test_lider_de_departamento_nao_acessa_eventos(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);

        $this->actingAs($lider)->get(route('eventos.index'))->assertForbidden();
        $this->actingAs($lider)->get(route('calendario.index'))->assertForbidden();
    }
}
