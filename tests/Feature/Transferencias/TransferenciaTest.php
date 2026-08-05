<?php

namespace Tests\Feature\Transferencias;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\TransferenciaSaida;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class TransferenciaTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_saida_muda_o_status_e_grava_historico(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $membro = Membro::factory()->create(['nome' => 'Irmão Que Parte']);

        $this->actingAs($secretaria)->post(route('transferencias.saida', $membro), [
            'igreja_destino' => 'Igreja Batista Central',
            'cidade_destino' => 'Várzea Grande',
            'estado_destino' => 'mt',
            'data_transferencia' => now()->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $membro->refresh();

        $this->assertSame(StatusMembro::Transferido, $membro->status);
        $this->assertDatabaseHas('transferencias_saida', [
            'membro_id' => $membro->id,
            'igreja_destino' => 'Igreja Batista Central',
            // A UF é normalizada para caixa alta antes de validar.
            'estado_destino' => 'MT',
        ]);
        $this->assertDatabaseHas('membro_historico_status', [
            'membro_id' => $membro->id,
            'status_anterior' => StatusMembro::Ativo->value,
            'status_novo' => StatusMembro::Transferido->value,
        ]);
    }

    public function test_saida_sem_igreja_destino_e_recusada(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $membro = Membro::factory()->create();

        $this->actingAs($secretaria)->post(route('transferencias.saida', $membro), [
            'data_transferencia' => now()->toDateString(),
        ])->assertSessionHasErrors('igreja_destino');
    }

    public function test_saida_com_data_futura_e_recusada(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $membro = Membro::factory()->create();

        $this->actingAs($secretaria)->post(route('transferencias.saida', $membro), [
            'igreja_destino' => 'Outra Igreja',
            'data_transferencia' => now()->addMonth()->toDateString(),
        ])->assertSessionHasErrors('data_transferencia');
    }

    public function test_carta_de_transferencia_sai_em_pdf(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create([
            'cidade' => 'Cuiabá',
            'pastor_responsavel' => 'Pr. Celso',
        ]);
        $membro = Membro::factory()->batizado()->create([
            'congregacao_id' => $sede->id,
            'nome' => 'Irmã Recomendada',
        ]);

        $this->actingAs($secretaria)->post(route('transferencias.saida', $membro), [
            'igreja_destino' => 'Igreja Batista Esperança',
            'cidade_destino' => 'Rondonópolis',
            'estado_destino' => 'MT',
            'data_transferencia' => now()->toDateString(),
        ])->assertRedirect();

        $transferencia = TransferenciaSaida::firstWhere('membro_id', $membro->id);

        $resposta = $this->actingAs($secretaria)
            ->get(route('transferencias.carta', $transferencia))
            ->assertOk();

        $this->assertSame('application/pdf', $resposta->headers->get('content-type'));

        $html = view('pdf.carta-transferencia', [
            'transferencia' => $transferencia->load('membro.congregacao'),
        ])->render();

        $this->assertStringContainsString('Carta de Transferência', $html);
        $this->assertStringContainsString('Irmã Recomendada', $html);
        $this->assertStringContainsString('Igreja Batista Esperança', $html);
        $this->assertStringContainsString('Pr. Celso', $html);
    }

    public function test_listagem_separa_entradas_e_saidas(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        Membro::factory()->create([
            'nome' => 'Veio De Fora',
            'forma_entrada' => FormaEntrada::Transferencia,
            'igreja_anterior_nome' => 'Igreja Anterior',
            'data_recebimento' => now()->subMonth(),
        ]);

        $queSaiu = Membro::factory()->create(['nome' => 'Foi Embora']);
        $this->actingAs($secretaria)->post(route('transferencias.saida', $queSaiu), [
            'igreja_destino' => 'Outra Igreja',
            'data_transferencia' => now()->toDateString(),
        ]);

        $this->actingAs($secretaria)
            ->get(route('transferencias.index'))
            ->assertOk()
            ->assertInertia(
                fn ($pagina) => $pagina
                    ->component('Transferencias/Index')
                    ->has('entradas', 1)
                    ->where('entradas.0.nome', 'Veio De Fora')
                    ->has('saidas', 1)
                    ->where('saidas.0.nome', 'Foi Embora')
            );
    }

    public function test_usuario_de_outra_congregacao_nao_transfere(): void
    {
        $filialA = Congregacao::factory()->create();
        $filialB = Congregacao::factory()->create();

        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $filialA->id],
        );
        $membroDeOutra = Membro::factory()->create(['congregacao_id' => $filialB->id]);

        $this->actingAs($secretaria)->post(route('transferencias.saida', $membroDeOutra), [
            'igreja_destino' => 'Qualquer Igreja',
            'data_transferencia' => now()->toDateString(),
        ])->assertForbidden();
    }

    public function test_lider_de_departamento_nao_acessa_transferencias(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);

        $this->actingAs($lider)
            ->get(route('transferencias.index'))
            ->assertForbidden();
    }
}
