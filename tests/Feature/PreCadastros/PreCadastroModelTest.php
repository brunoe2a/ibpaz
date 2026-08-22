<?php

namespace Tests\Feature\PreCadastros;

use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Congregacao;
use App\Models\PreCadastro;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PreCadastroModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_proposta_pendente_ocupa_o_cpf_pendente(): void
    {
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $this->assertSame('00474330192', $proposta->cpf_pendente);
    }

    /**
     * R4-1: o hook nao pode depender de quem cria a proposta lembrar de
     * passar `status` — o default fica na coluna (`default('pendente')`)
     * justamente para quem esquecer. Por isso este teste cria via
     * `PreCadastro::create()` direto, sem passar por `status` nenhum, ao
     * inves de usar a factory (que sempre define `status` explicitamente).
     */
    public function test_proposta_sem_status_explicito_ocupa_o_cpf_pendente_mesmo_assim(): void
    {
        $congregacao = Congregacao::factory()->create();

        $proposta = PreCadastro::create([
            'congregacao_id' => $congregacao->id,
            'origem' => OrigemPreCadastro::LinkPublico,
            'nome' => 'Fulano de Tal',
            'cpf' => '00474330192',
        ]);

        $this->assertSame('00474330192', $proposta->cpf_pendente);
    }

    public function test_duas_propostas_pendentes_com_o_mesmo_cpf_sao_impedidas_pelo_banco(): void
    {
        PreCadastro::factory()->create(['cpf' => '00474330192']);

        try {
            PreCadastro::factory()->create(['cpf' => '00474330192']);
            $this->fail('Esperava QueryException do indice unico de cpf_pendente.');
        } catch (QueryException $e) {
            // R4-3: fixa a asserção na constraint que o desenho promete — não
            // basta "alguma" QueryException, tem que ser o unique de
            // `cpf_pendente`, senão um NOT NULL novo ou outro índice único
            // manteria o teste verde mesmo com a garantia de CPF já podre.
            $this->assertStringContainsString('cpf_pendente', $e->getMessage());
        }

        $this->assertSame(1, PreCadastro::query()->count());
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

    /**
     * R4-4: `logOnly()` deve gravar a decisao (o campo de controle `status`)
     * sem nunca gravar o payload da ficha (`cpf`) — nem nos valores novos,
     * nem nos antigos, porque `attribute_changes` sobrevive ao delete da
     * linha e nao tem limpeza automatica agendada.
     */
    public function test_mudanca_de_status_grava_activity_log_sem_expor_o_cpf(): void
    {
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $proposta->status = StatusPreCadastro::Aprovado;
        $proposta->save();

        $atividades = Activity::query()
            ->where('subject_type', PreCadastro::class)
            ->where('subject_id', $proposta->id)
            ->get();

        $this->assertNotEmpty($atividades, 'Esperava pelo menos uma atividade registrada.');

        foreach ($atividades as $atividade) {
            $this->assertArrayNotHasKey('cpf', $atividade->attribute_changes['attributes'] ?? []);
            $this->assertArrayNotHasKey('cpf', $atividade->attribute_changes['old'] ?? []);
        }

        $atividadeDeAprovacao = $atividades->last();
        $this->assertArrayHasKey('status', $atividadeDeAprovacao->attribute_changes['attributes'] ?? []);
    }
}
