<?php

namespace Tests\Feature\Eventos;

use App\Enums\CategoriaMovimentoEvento;
use App\Enums\StatusEvento;
use App\Enums\StatusInscricao;
use App\Enums\TipoMovimentoEvento;
use App\Models\Congregacao;
use App\Models\Evento;
use App\Models\EventoInscricao;
use App\Models\EventoMovimento;
use App\Models\Membro;
use App\Services\FinanceiroDoEvento;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

/**
 * O critério de aceite da etapa é "o relatório bate com os lançamentos".
 * Estes testes atacam exatamente isso.
 */
class EventoFinanceiroTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_inscricao_paga_gera_entrada(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->pago(50)->create(['congregacao_id' => $sede->id]);
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)->post(route('eventos.inscricoes.store', $evento), [
            'membro_id' => $membro->id,
            'data_inscricao' => now()->toDateString(),
            'valor_pago' => 50,
            'status' => StatusInscricao::Confirmada->value,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $movimento = EventoMovimento::first();

        $this->assertNotNull($movimento);
        $this->assertSame(TipoMovimentoEvento::Entrada, $movimento->tipo);
        $this->assertSame(CategoriaMovimentoEvento::Inscricao, $movimento->categoria);
        $this->assertSame('50.00', $movimento->valor);
        $this->assertSame(50.0, $evento->fresh()->saldo());
    }

    public function test_inscricao_gratuita_nao_gera_movimento(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)->post(route('eventos.inscricoes.store', $evento), [
            'nome_visitante' => 'Visitante Gratuito',
            'data_inscricao' => now()->toDateString(),
            'valor_pago' => 0,
            'status' => StatusInscricao::Confirmada->value,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(0, EventoMovimento::count());
    }

    public function test_cancelar_inscricao_confirmada_estorna(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->pago(80)->create(['congregacao_id' => $sede->id]);

        $inscricao = $evento->inscricoes()->create([
            'nome_visitante' => 'Quem desistiu',
            'data_inscricao' => now()->toDateString(),
            'valor_pago' => 80,
            'status' => StatusInscricao::Confirmada,
        ]);

        // A entrada da inscrição existe antes do cancelamento.
        app(FinanceiroDoEvento::class)->sincronizarInscricao($inscricao);
        $this->assertSame(80.0, $evento->fresh()->saldo());

        $this->actingAs($secretaria)
            ->post(route('eventos.inscricoes.cancelar', ['evento' => $evento, 'inscricao' => $inscricao]))
            ->assertRedirect()->assertSessionHasNoErrors();

        $inscricao->refresh();

        $this->assertSame(StatusInscricao::Cancelada, $inscricao->status);
        // O dinheiro entrou de verdade e saiu de verdade: as duas linhas ficam,
        // e o saldo volta a zero.
        $this->assertSame(0.0, $evento->fresh()->saldo());
        $this->assertSame(1, EventoMovimento::where('tipo', TipoMovimentoEvento::Saida->value)->count());
    }

    public function test_compra_paga_gera_saida_e_editar_nao_duplica(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)->post(route('eventos.compras.store', $evento), [
            'item' => 'Refrigerante',
            'quantidade' => 10,
            'unidade' => 'un',
            'valor_previsto' => 100,
            'valor_pago' => 90,
            'comprado' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $compra = $evento->compras()->first();

        $this->assertSame(-90.0, $evento->fresh()->saldo());
        $this->assertSame(1, EventoMovimento::count());

        // Corrigir o valor não pode empilhar um segundo lançamento.
        $this->actingAs($secretaria)->put(
            route('eventos.compras.update', ['evento' => $evento, 'compra' => $compra]),
            [
                'item' => 'Refrigerante',
                'quantidade' => 10,
                'unidade' => 'un',
                'valor_previsto' => 100,
                'valor_pago' => 120,
                'comprado' => true,
            ],
        )->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, EventoMovimento::count());
        $this->assertSame(-120.0, $evento->fresh()->saldo());
    }

    public function test_item_nao_comprado_nao_gera_saida(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)->post(route('eventos.compras.store', $evento), [
            'item' => 'Ainda vou comprar',
            'quantidade' => 1,
            'valor_previsto' => 50,
            'comprado' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(0, EventoMovimento::count());
    }

    public function test_cantina_gera_entrada_com_o_total(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)->post(route('eventos.cantina.store', $evento), [
            'produto' => 'Cachorro-quente',
            'preco_venda' => 8.50,
            'quantidade_vendida' => 20,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(170.0, $evento->fresh()->saldo());
        $this->assertSame(
            CategoriaMovimentoEvento::Cantina,
            EventoMovimento::first()->categoria,
        );
    }

    public function test_relatorio_bate_com_os_lancamentos(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->pago(30)->create(['congregacao_id' => $sede->id]);

        // Entradas: 2 inscrições (60) + cantina (100) + oferta manual (200)
        foreach (['Um', 'Dois'] as $nome) {
            $this->actingAs($secretaria)->post(route('eventos.inscricoes.store', $evento), [
                'nome_visitante' => $nome,
                'data_inscricao' => now()->toDateString(),
                'valor_pago' => 30,
                'status' => StatusInscricao::Confirmada->value,
            ]);
        }

        $this->actingAs($secretaria)->post(route('eventos.cantina.store', $evento), [
            'produto' => 'Pastel',
            'preco_venda' => 10,
            'quantidade_vendida' => 10,
        ]);

        $this->actingAs($secretaria)->post(route('eventos.movimentos.store', $evento), [
            'tipo' => TipoMovimentoEvento::Entrada->value,
            'categoria' => CategoriaMovimentoEvento::Oferta->value,
            'descricao' => 'Oferta do último dia',
            'valor' => 200,
            'data_movimento' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        // Saída: compra (90)
        $this->actingAs($secretaria)->post(route('eventos.compras.store', $evento), [
            'item' => 'Massa de pastel',
            'quantidade' => 5,
            'valor_pago' => 90,
            'comprado' => true,
        ]);

        $resumo = app(FinanceiroDoEvento::class)->resumo($evento->fresh());

        $this->assertSame(360.0, $resumo['entradas']);
        $this->assertSame(90.0, $resumo['saidas']);
        $this->assertSame(270.0, $resumo['saldo']);
        $this->assertSame(270.0, $evento->fresh()->saldo());
    }

    public function test_categoria_automatica_nao_pode_ser_lancada_a_mao(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $evento = Evento::factory()->create();

        $this->actingAs($secretaria)->post(route('eventos.movimentos.store', $evento), [
            'tipo' => TipoMovimentoEvento::Entrada->value,
            'categoria' => CategoriaMovimentoEvento::Inscricao->value,
            'descricao' => 'Tentando duplicar',
            'valor' => 100,
            'data_movimento' => now()->toDateString(),
        ])->assertSessionHasErrors('categoria');
    }

    public function test_lancamento_automatico_nao_pode_ser_removido_na_mao(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->pago(40)->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)->post(route('eventos.inscricoes.store', $evento), [
            'nome_visitante' => 'Pagante',
            'data_inscricao' => now()->toDateString(),
            'valor_pago' => 40,
            'status' => StatusInscricao::Confirmada->value,
        ]);

        $movimento = EventoMovimento::first();

        $this->actingAs($secretaria)->delete(
            route('eventos.movimentos.destroy', ['evento' => $evento, 'movimento' => $movimento]),
        )->assertRedirect();

        $this->assertSame(1, EventoMovimento::count());
    }

    public function test_evento_concluido_bloqueia_lancamentos_para_secretaria(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()
            ->comStatus(StatusEvento::Concluido)
            ->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)->post(route('eventos.compras.store', $evento), [
            'item' => 'Tarde demais',
            'quantidade' => 1,
        ])->assertForbidden();
    }

    public function test_administrador_ainda_corrige_evento_concluido(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()
            ->comStatus(StatusEvento::Concluido)
            ->create(['congregacao_id' => $sede->id]);

        $this->actingAs($admin)->post(route('eventos.compras.store', $evento), [
            'item' => 'Correção após o evento',
            'quantidade' => 1,
            'valor_pago' => 25,
            'comprado' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(-25.0, $evento->fresh()->saldo());
    }

    public function test_vagas_esgotadas_recusam_nova_inscricao(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $evento = Evento::factory()->comVagas(1)->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)->post(route('eventos.inscricoes.store', $evento), [
            'nome_visitante' => 'Primeiro',
            'data_inscricao' => now()->toDateString(),
            'valor_pago' => 0,
            'status' => StatusInscricao::Confirmada->value,
        ])->assertRedirect();

        $this->actingAs($secretaria)->post(route('eventos.inscricoes.store', $evento), [
            'nome_visitante' => 'Ficou de fora',
            'data_inscricao' => now()->toDateString(),
            'valor_pago' => 0,
            'status' => StatusInscricao::Confirmada->value,
        ])->assertRedirect();

        $this->assertSame(1, EventoInscricao::count());
    }

    public function test_inscricao_sem_membro_nem_visitante_e_recusada(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $evento = Evento::factory()->create();

        $this->actingAs($secretaria)->post(route('eventos.inscricoes.store', $evento), [
            'data_inscricao' => now()->toDateString(),
            'valor_pago' => 0,
            'status' => StatusInscricao::Confirmada->value,
        ])->assertSessionHasErrors('membro_id');
    }
}
