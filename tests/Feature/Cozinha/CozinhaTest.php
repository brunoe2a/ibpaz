<?php

namespace Tests\Feature\Cozinha;

use App\Enums\StatusEscala;
use App\Enums\TurnoRefeicao;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\EscalaRefeicao;
use App\Models\Membro;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class CozinhaTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private function domingoPassado(): string
    {
        return now()->previous('Sunday')->toDateString();
    }

    private function proximoDomingo(): string
    {
        return now()->next('Sunday')->toDateString();
    }

    public function test_pastor_cria_escala_com_equipe(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $cozinheira = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $ajudante = Membro::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($pastor)->post(route('cozinha.store'), [
            'congregacao_id' => $sede->id,
            'data_escala' => $this->proximoDomingo(),
            'turno' => TurnoRefeicao::Manha->value,
            'status' => StatusEscala::Planejada->value,
            'cardapio' => 'Arroz, feijão tropeiro e salada.',
            'equipe' => [
                ['membro_id' => $cozinheira->id, 'funcao' => 'Cozinha'],
                ['membro_id' => $ajudante->id, 'funcao' => 'Servir'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $escala = EscalaRefeicao::first();

        $this->assertNotNull($escala);
        $this->assertSame(2, $escala->equipe()->count());
        $this->assertSame('Cozinha', $escala->equipe()->first()->funcao);
    }

    public function test_nao_permite_duas_escalas_no_mesmo_turno(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $domingo = $this->proximoDomingo();

        EscalaRefeicao::factory()->na($domingo)->create([
            'congregacao_id' => $sede->id,
            'turno' => TurnoRefeicao::Manha,
        ]);

        $this->actingAs($pastor)->post(route('cozinha.store'), [
            'congregacao_id' => $sede->id,
            'data_escala' => $domingo,
            'turno' => TurnoRefeicao::Manha->value,
            'status' => StatusEscala::Planejada->value,
        ])->assertSessionHasErrors('turno');

        $this->assertSame(1, EscalaRefeicao::count());
    }

    public function test_permite_os_dois_turnos_no_mesmo_domingo(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $domingo = $this->proximoDomingo();

        EscalaRefeicao::factory()->na($domingo)->create([
            'congregacao_id' => $sede->id,
            'turno' => TurnoRefeicao::Manha,
        ]);

        $this->actingAs($pastor)->post(route('cozinha.store'), [
            'congregacao_id' => $sede->id,
            'data_escala' => $domingo,
            'turno' => TurnoRefeicao::Noite->value,
            'status' => StatusEscala::Planejada->value,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, EscalaRefeicao::count());
    }

    public function test_realizada_no_futuro_e_recusada(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($pastor)->post(route('cozinha.store'), [
            'congregacao_id' => $sede->id,
            'data_escala' => now()->addMonth()->toDateString(),
            'turno' => TurnoRefeicao::Manha->value,
            'status' => StatusEscala::Realizada->value,
        ])->assertSessionHasErrors('status');
    }

    public function test_realizada_a_partir_da_data_e_aceita(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($pastor)->post(route('cozinha.store'), [
            'congregacao_id' => $sede->id,
            'data_escala' => $this->domingoPassado(),
            'turno' => TurnoRefeicao::Noite->value,
            'status' => StatusEscala::Realizada->value,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(StatusEscala::Realizada, EscalaRefeicao::first()->status);
    }

    public function test_membro_repetido_na_equipe_nao_duplica(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($pastor)->post(route('cozinha.store'), [
            'congregacao_id' => $sede->id,
            'data_escala' => $this->proximoDomingo(),
            'turno' => TurnoRefeicao::Manha->value,
            'status' => StatusEscala::Planejada->value,
            'equipe' => [
                ['membro_id' => $membro->id, 'funcao' => 'Cozinha'],
                ['membro_id' => $membro->id, 'funcao' => 'Servir'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, EscalaRefeicao::first()->equipe()->count());
    }

    public function test_membro_de_outra_congregacao_nao_entra_na_equipe(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();
        $deFora = Membro::factory()->create(['congregacao_id' => $filial->id]);

        $this->actingAs($pastor)->post(route('cozinha.store'), [
            'congregacao_id' => $sede->id,
            'data_escala' => $this->proximoDomingo(),
            'turno' => TurnoRefeicao::Manha->value,
            'status' => StatusEscala::Planejada->value,
            'equipe' => [['membro_id' => $deFora->id]],
        ])->assertSessionHasErrors('equipe.0.membro_id');
    }

    public function test_sugestao_de_equipe_traz_os_participantes_do_departamento(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $departamento = Departamento::factory()->create(['congregacao_id' => $sede->id]);

        $ativo = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $quesaiu = Membro::factory()->create(['congregacao_id' => $sede->id]);

        $departamento->participantes()->create([
            'membro_id' => $ativo->id,
            'data_entrada' => now()->subYear(),
            'funcao' => 'Cozinha',
        ]);
        $departamento->participantes()->create([
            'membro_id' => $quesaiu->id,
            'data_entrada' => now()->subYears(2),
            'data_saida' => now()->subMonth(),
        ]);

        $this->actingAs($pastor)
            ->getJson(route('cozinha.sugestao-equipe', $departamento))
            ->assertOk()
            // Só quem ainda está no departamento.
            ->assertJsonCount(1, 'membros')
            ->assertJsonPath('membros.0.membro_id', $ativo->id)
            ->assertJsonPath('membros.0.funcao', 'Cozinha');
    }

    public function test_visao_mensal_lista_os_domingos_do_mes(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        // Agosto de 2026 tem 5 domingos (2, 9, 16, 23 e 30).
        $this->actingAs($pastor)
            ->get(route('cozinha.index', ['mes' => '2026-08']))
            ->assertOk()
            ->assertInertia(
                fn ($pagina) => $pagina
                    ->component('Cozinha/Index')
                    ->has('domingos', 5)
                    ->where('domingos.0', '2026-08-02')
                    ->where('mes.mes', 8)
            );
    }

    public function test_escala_sem_responsavel_aparece_na_estatistica(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();

        EscalaRefeicao::factory()->create([
            'congregacao_id' => $sede->id,
            'data' => now()->startOfMonth()->next('Sunday'),
        ]);

        $this->actingAs($pastor)
            ->get(route('cozinha.index', ['mes' => now()->format('Y-m')]))
            ->assertOk()
            ->assertInertia(
                fn ($pagina) => $pagina
                    ->component('Cozinha/Index')
                    ->where('estatisticas.sem_responsavel', 1)
            );
    }

    public function test_pdf_do_mes_sai_com_a_escala(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();
        $departamento = Departamento::factory()->create([
            'congregacao_id' => $sede->id,
            'nome' => 'Dejoca',
        ]);

        $escala = EscalaRefeicao::factory()->create([
            'congregacao_id' => $sede->id,
            'departamento_id' => $departamento->id,
            'data' => now()->startOfMonth()->next('Sunday'),
            'cardapio' => 'Feijoada',
        ]);

        $resposta = $this->actingAs($pastor)
            ->get(route('cozinha.pdf', ['mes' => now()->format('Y-m')]))
            ->assertOk();

        $this->assertSame('application/pdf', $resposta->headers->get('content-type'));

        $html = view('pdf.escala-cozinha', [
            'escalas' => EscalaRefeicao::with(['departamento', 'membroResponsavel', 'equipe.membro'])->get(),
            'mesRotulo' => 'Agosto de 2026',
            'congregacaoNome' => 'IBPaz Sede',
        ])->render();

        $this->assertStringContainsString('Escala da Cozinha', $html);
        $this->assertStringContainsString('Dejoca', $html);
        $this->assertStringContainsString('Feijoada', $html);
        $this->assertNotNull($escala->id);
    }

    public function test_secretaria_visualiza_mas_nao_cria_escala(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->get(route('cozinha.index'))->assertOk();

        $this->actingAs($secretaria)->post(route('cozinha.store'), [
            'congregacao_id' => $sede->id,
            'data_escala' => $this->proximoDomingo(),
            'turno' => TurnoRefeicao::Manha->value,
            'status' => StatusEscala::Planejada->value,
        ])->assertForbidden();
    }

    public function test_usuario_de_outra_congregacao_nao_edita_a_escala(): void
    {
        $filialA = Congregacao::factory()->create();
        $escalaDeOutra = EscalaRefeicao::factory()->create();

        $lider = $this->usuarioComPapel(
            Permissoes::PAPEL_LIDER_DEPARTAMENTO,
            ['congregacao_id' => $filialA->id],
        );
        $lider->givePermissionTo('cozinha.editar');
        $lider = $lider->fresh();

        // Caminho 1 — mandando a congregação da escala alheia: a regra
        // `CongregacaoPermitida` barra ainda na validação, antes de o código
        // chegar perto do registro.
        $this->actingAs($lider)->put(route('cozinha.update', $escalaDeOutra), [
            'congregacao_id' => $escalaDeOutra->congregacao_id,
            'data_escala' => $escalaDeOutra->data->toDateString(),
            'turno' => $escalaDeOutra->turno->value,
            'status' => StatusEscala::Confirmada->value,
        ])->assertSessionHasErrors('congregacao_id');

        // Caminho 2 — mandando a própria congregação para tentar "puxar" a
        // escala: aí quem barra é o `garantirAcesso`, com 403.
        $this->actingAs($lider)->put(route('cozinha.update', $escalaDeOutra), [
            'congregacao_id' => $filialA->id,
            'data_escala' => $escalaDeOutra->data->toDateString(),
            'turno' => $escalaDeOutra->turno->value,
            'status' => StatusEscala::Confirmada->value,
        ])->assertForbidden();

        $this->assertSame(
            StatusEscala::Planejada,
            $escalaDeOutra->fresh()->status,
        );
    }
}
