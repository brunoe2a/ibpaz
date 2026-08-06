<?php

namespace Tests\Feature\Seguranca;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Models\Congregacao;
use App\Models\Membro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Direito de exclusao da LGPD.
 *
 * O ponto do comando e a linha entre "o que identifica a pessoa" e "o que a
 * igreja conta" — e e isso que estes testes fixam.
 */
class AnonimizarMembroTest extends TestCase
{
    use RefreshDatabase;

    public function test_apaga_tudo_que_identifica_o_membro(): void
    {
        $sede = Congregacao::factory()->sede()->create();

        $membro = Membro::factory()->create([
            'congregacao_id' => $sede->id,
            'nome' => 'Rebeca Andrade',
            'email' => 'rebeca@exemplo.test',
            'celular' => '65999998888',
            'endereco' => 'Rua das Palmeiras, 120',
            'nome_mae' => 'Marta Andrade',
            'conjuge_nome' => 'Tiago Andrade',
            'observacoes' => 'Prefere ser chamada de Bequinha.',
            'talentos' => 'Toca violao',
        ]);

        $membro->filhos()->createMany([
            ['nome' => 'Ana Andrade', 'data_nascimento' => now()->subYears(8)],
            ['nome' => 'Davi Andrade', 'data_nascimento' => now()->subYears(5)],
        ]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])
            ->assertSuccessful();

        $membro = Membro::withTrashed()->find($membro->id);

        $this->assertNotNull($membro);
        $this->assertSame("Membro anonimizado #{$membro->id}", $membro->nome);
        $this->assertNull($membro->email);
        $this->assertNull($membro->celular);
        $this->assertNull($membro->endereco);
        $this->assertNull($membro->nome_mae);
        $this->assertNull($membro->conjuge_nome);
        $this->assertNull($membro->observacoes);
        $this->assertNull($membro->talentos);
        $this->assertNull($membro->data_nascimento);
        $this->assertSame(0, $membro->filhos()->count());
    }

    public function test_o_que_a_igreja_conta_permanece(): void
    {
        $sede = Congregacao::factory()->sede()->create();

        $membro = Membro::factory()->create([
            'congregacao_id' => $sede->id,
            'forma_entrada' => FormaEntrada::Batismo,
            'batismo_data' => now()->subYear(),
            'data_recebimento' => now()->subYear(),
        ]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])
            ->assertSuccessful();

        $membro = Membro::withTrashed()->find($membro->id);

        $this->assertNotNull($membro);
        $this->assertSame($sede->id, $membro->congregacao_id);
        $this->assertSame(FormaEntrada::Batismo, $membro->forma_entrada);
        $this->assertNotNull($membro->batismo_data);
        $this->assertNotNull($membro->data_recebimento);
    }

    public function test_a_ficha_sai_do_sistema_como_desligada_e_arquivada(): void
    {
        $membro = Membro::factory()->create(['status' => StatusMembro::Ativo]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])
            ->assertSuccessful();

        // Nao aparece em nenhuma listagem...
        $this->assertNull(Membro::find($membro->id));

        // ...mas o registro continua la, desligado.
        $arquivado = Membro::withTrashed()->find($membro->id);

        $this->assertNotNull($arquivado);
        $this->assertNotNull($arquivado->deleted_at);
        $this->assertSame(StatusMembro::Desligado, $arquivado->status);
    }

    public function test_o_pedido_do_titular_fica_registrado_no_log(): void
    {
        $membro = Membro::factory()->create();

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('activity_log', [
            'subject_id' => $membro->id,
            'description' => 'Ficha anonimizada a pedido do titular (LGPD)',
        ]);
    }

    public function test_motivos_escritos_a_mao_no_historico_saem_junto(): void
    {
        $membro = Membro::factory()->create();

        $membro->historicoStatus()->create([
            'status_anterior' => StatusMembro::Ativo,
            'status_novo' => StatusMembro::Inativo,
            'data' => now(),
            'motivo' => 'Afastou-se apos o divorcio.',
        ]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])
            ->assertSuccessful();

        $this->assertDatabaseMissing('membro_historico_status', [
            'motivo' => 'Afastou-se apos o divorcio.',
        ]);
    }

    public function test_membro_inexistente_falha_sem_quebrar(): void
    {
        $this->artisan('ibpaz:anonimizar-membro', ['membro' => 9999, '--force' => true])
            ->assertFailed();
    }

    public function test_sem_confirmacao_nada_e_alterado(): void
    {
        $membro = Membro::factory()->create(['nome' => 'Priscila Duarte']);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id])
            ->expectsConfirmation('Confirma a anonimizacao?', 'no')
            ->assertSuccessful();

        $this->assertSame('Priscila Duarte', $membro->fresh()?->nome);
    }
}
