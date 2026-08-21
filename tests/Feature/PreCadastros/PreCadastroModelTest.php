<?php

namespace Tests\Feature\PreCadastros;

use App\Enums\StatusPreCadastro;
use App\Models\PreCadastro;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreCadastroModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_proposta_pendente_ocupa_o_cpf_pendente(): void
    {
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $this->assertSame('00474330192', $proposta->cpf_pendente);
    }

    public function test_duas_propostas_pendentes_com_o_mesmo_cpf_sao_impedidas_pelo_banco(): void
    {
        PreCadastro::factory()->create(['cpf' => '00474330192']);

        $this->expectException(QueryException::class);

        PreCadastro::factory()->create(['cpf' => '00474330192']);
    }

    public function test_resolver_a_proposta_libera_o_cpf_pendente(): void
    {
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $proposta->status = StatusPreCadastro::Aprovado;
        $proposta->save();

        $this->assertNull($proposta->fresh()?->cpf_pendente);

        // E agora uma proposta nova para a mesma pessoa cabe.
        $nova = PreCadastro::factory()->create(['cpf' => '00474330192']);
        $this->assertSame('00474330192', $nova->cpf_pendente);
    }

    public function test_scope_pendentes_ignora_resolvidas(): void
    {
        PreCadastro::factory()->create(['cpf' => '00474330192']);
        PreCadastro::factory()->create([
            'cpf' => '06361063909',
            'status' => StatusPreCadastro::Recusado,
        ]);

        $this->assertSame(1, PreCadastro::query()->pendentes()->count());
    }
}
