<?php

namespace Tests\Feature\Seguranca;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\StatusPreCadastro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Models\User;
use App\Services\FotoDePreCadastro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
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
            'cpf' => '52998224725',
            'cidade' => 'Cuiabá',
            'estado' => 'MT',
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
        // O CPF e o identificador mais forte da ficha — e exatamente o que
        // faltava sair aqui antes desta correcao (achado critico da revisao
        // final): o comando apagava nome, contato e familia, mas deixava o
        // CPF intacto na linha anonimizada.
        $this->assertNull($membro->cpf);
        $this->assertNull($membro->cidade);
        $this->assertNull($membro->estado);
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

    /**
     * Achado CRITICO da revisao final: `Membro::getActivitylogOptions()` usa
     * `logFillable()->logOnlyDirty()` — o `forceFill()->save()` que zera o
     * CPF era exatamente o que gravava o CPF **de volta**, em
     * `attribute_changes.old`, numa tabela sem limpeza automatica agendada
     * (`activitylog:clean` nunca e chamado em `routes/console.php`). O
     * mesmo raciocinio de `PreCadastroModelTest::
     * test_mudanca_de_status_grava_activity_log_sem_expor_o_cpf` (que ja
     * fixava essa garantia para `pre_cadastros` via `logOnly()`), agora para
     * `Membro`.
     */
    public function test_anonimizacao_nao_vaza_dados_pessoais_no_activity_log(): void
    {
        $membro = Membro::factory()->create([
            'nome' => 'Rebeca Andrade',
            'cpf' => '52998224725',
            'cidade' => 'Cuiabá',
            'estado' => 'MT',
            'endereco' => 'Rua das Palmeiras, 120',
        ]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])
            ->assertSuccessful();

        $atividades = Activity::query()
            ->where('subject_type', Membro::class)
            ->where('subject_id', $membro->id)
            ->get();

        $this->assertNotEmpty($atividades, 'Esperava pelo menos uma atividade registrada.');

        // Comparacao de valor, nao de chave: `Membro` usa `logFillable()`
        // (nao `logOnly()`, como `PreCadastro`), entao `cpf`/`cidade`/
        // `estado`/`endereco` sao chaves legitimas em mais de um evento —
        // `created` grava o valor original em `attributes` (a ficha nasceu
        // com ele), e o `deleted` que fecha a transacao grava um snapshot
        // em `old` que **inclui essas chaves com valor `null`** (o soft
        // delete acontece depois do scrub, entao o snapshot já está limpo).
        // `assertArrayNotHasKey` reprovaria esse `null` legitimo so por a
        // chave existir. O que este achado proibe e o valor **original**
        // aparecer como "antigo" em algum evento — so a propria
        // anonimizacao mudaria esses campos, e ela roda inteira dentro de
        // `withoutLogging()`.
        $valoresOriginais = [
            'cpf' => '52998224725',
            'cidade' => 'Cuiabá',
            'estado' => 'MT',
            'nome' => 'Rebeca Andrade',
            'endereco' => 'Rua das Palmeiras, 120',
        ];

        foreach ($atividades as $atividade) {
            foreach ($valoresOriginais as $campo => $valorOriginal) {
                $antigo = $atividade->attribute_changes['old'][$campo] ?? null;
                $this->assertNotSame(
                    $valorOriginal,
                    $antigo,
                    "O evento '{$atividade->event}' vazou o valor original de '{$campo}' em attribute_changes.old.",
                );
            }
        }

        // O log manual continua de fora do `withoutLogging()` — a prova de
        // que o pedido aconteceu nao pode sumir junto com o dado pessoal.
        $this->assertTrue(
            $atividades->contains(
                fn (Activity $a): bool => $a->description === 'Ficha anonimizada a pedido do titular (LGPD)',
            ),
        );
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

    /**
     * Achado da revisao final: `pre_cadastros` guarda o mesmo payload
     * pessoal da ficha e nunca tinha caminho de apagamento — a aprovacao
     * copia os dados para `Membro`, mas a proposta original sobrevivia
     * intacta ao pedido de exclusao do titular.
     */
    public function test_pre_cadastro_ligado_ao_membro_e_anonimizado_junto(): void
    {
        Storage::fake('local');

        $revisor = User::factory()->create();
        $membro = Membro::factory()->create(['cpf' => '52998224725']);

        $caminhoFoto = FotoDePreCadastro::PASTA.'/foto-proposta.jpg';
        Storage::disk('local')->put($caminhoFoto, 'conteudo-fake');

        $proposta = PreCadastro::factory()->create([
            'membro_id' => $membro->id,
            'status' => StatusPreCadastro::Aprovado,
            'nome' => 'Rebeca Andrade',
            'cpf' => '52998224725',
            'endereco' => 'Rua das Palmeiras, 120',
            'foto' => $caminhoFoto,
            'revisado_por' => $revisor->id,
            'revisado_em' => now(),
            'motivo_recusa' => null,
        ]);

        $proposta->filhos()->create(['nome' => 'Ana Andrade', 'data_nascimento' => now()->subYears(8)]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])
            ->assertSuccessful();

        $proposta = $proposta->fresh();

        $this->assertNotNull($proposta);
        $this->assertSame("Pré-cadastro anonimizado #{$proposta->id}", $proposta->nome);
        $this->assertNull($proposta->cpf);
        $this->assertNull($proposta->endereco);
        $this->assertNull($proposta->foto);
        $this->assertSame(0, $proposta->filhos()->count());
        Storage::disk('local')->assertMissing($caminhoFoto);

        // A decisao (quem revisou, quando, o status) tem valor de auditoria
        // e continua la — so o payload pessoal sai.
        $this->assertSame(StatusPreCadastro::Aprovado, $proposta->status);
        $this->assertSame($revisor->id, $proposta->revisado_por);
        $this->assertNotNull($proposta->revisado_em);
    }

    /**
     * Uma duplicata em quarentena nunca chega a ganhar `membro_id` — mas
     * carrega o mesmo CPF do titular que pediu a exclusao. Sem casar por
     * CPF tambem, essa linha sobreviveria com o CPF intacto.
     */
    public function test_pre_cadastro_orfao_com_mesmo_cpf_tambem_e_anonimizado(): void
    {
        $membro = Membro::factory()->create(['cpf' => '52998224725']);

        $duplicataEmQuarentena = PreCadastro::factory()->create([
            'membro_id' => null,
            'status' => StatusPreCadastro::Quarentena,
            'nome' => 'Rebeca A. Silva',
            'cpf' => '52998224725',
            'motivo_recusa' => null,
        ]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])
            ->assertSuccessful();

        $duplicataEmQuarentena = $duplicataEmQuarentena->fresh();

        $this->assertNotNull($duplicataEmQuarentena);
        $this->assertNull($duplicataEmQuarentena->cpf);
        $this->assertSame(
            "Pré-cadastro anonimizado #{$duplicataEmQuarentena->id}",
            $duplicataEmQuarentena->nome,
        );
    }

    /**
     * Achado Important da revisao final, mesma falha do achado critico —
     * `PreCadastro::getActivitylogOptions()` usa `logOnly(['status',
     * 'membro_id', 'origem', 'revisado_por', 'revisado_em', 'motivo_recusa'])`
     * de proposito estreito (docblock do model: nao duplicar o payload
     * pessoal no log). `motivo_recusa` esta nessa lista curta — zera-lo
     * sem `withoutLogging()` gravaria o texto escrito a mao em
     * `attribute_changes.old` mesmo saindo da coluna.
     */
    public function test_anonimizacao_do_pre_cadastro_nao_vaza_o_motivo_de_recusa_no_log(): void
    {
        $membro = Membro::factory()->create(['cpf' => '52998224725']);

        $proposta = PreCadastro::factory()->create([
            'membro_id' => $membro->id,
            'status' => StatusPreCadastro::Recusado,
            'cpf' => '52998224725',
            'motivo_recusa' => 'Ficha duplicada da Joana Silva, já cadastrada em 2019.',
        ]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])
            ->assertSuccessful();

        $this->assertNull($proposta->fresh()?->motivo_recusa);

        $atividades = Activity::query()
            ->where('subject_type', PreCadastro::class)
            ->where('subject_id', $proposta->id)
            ->get();

        foreach ($atividades as $atividade) {
            // So `old`, nao `attributes` — `motivo_recusa` esta no
            // `logOnly()` de `PreCadastro` de proposito (e um campo de
            // controle), entao o evento de `created` do factory
            // legitimamente carrega o texto original em `attributes` (a
            // proposta nasceu recusada com aquele motivo). O que este
            // achado impede e o motivo aparecer como valor **antigo** —
            // exclusivo da propria anonimizacao, que roda dentro de
            // `withoutLogging()`.
            $this->assertArrayNotHasKey('motivo_recusa', $atividade->attribute_changes['old'] ?? []);
        }
    }

    /**
     * Achado da revisao final: uma proposta pendente com CPF zerado passaria
     * batido por `AprovarPreCadastro::garantirCpfLivre()` (early return em
     * CPF nulo) — um clique em "Aprovar" criaria um `Membro` em branco
     * chamado "Pré-cadastro anonimizado #id". Testa os dois casos que o
     * comando pode encontrar pendente: ligada por `membro_id` (atualizacao
     * ainda nao revisada) e orfa casada so por CPF (duplicata pendente que
     * nunca foi resolvida).
     */
    public function test_pre_cadastro_pendente_ligado_por_membro_id_sai_da_fila_ao_ser_anonimizada(): void
    {
        $membro = Membro::factory()->create(['cpf' => '52998224725']);

        $atualizacaoPendente = PreCadastro::factory()->create([
            'membro_id' => $membro->id,
            'status' => StatusPreCadastro::Pendente,
            'cpf' => '52998224725',
        ]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])
            ->assertSuccessful();

        $atualizacaoPendente = $atualizacaoPendente->fresh();

        $this->assertSame(StatusPreCadastro::Recusado, $atualizacaoPendente?->status);
        $this->assertNull($atualizacaoPendente?->motivo_recusa);
        $this->assertSame(0, PreCadastro::query()->pendentes()->count());
    }

    /**
     * Este e o caso que de fato criava a ficha em branco: uma duplicata
     * orfa (sem `membro_id`) casada so por CPF. A proposta ligada por
     * `membro_id` ja esbarraria em `FichaAlvoIndisponivel` na aprovacao
     * (o `Membro` saiu com soft delete) — mas `criar()` (o caminho de uma
     * proposta **sem** `membro_id`) so confere `garantirCpfLivre()`, que
     * devolve cedo demais quando o CPF ja esta nulo.
     */
    public function test_pre_cadastro_orfao_pendente_sai_da_fila_ao_ser_anonimizada(): void
    {
        $membro = Membro::factory()->create(['cpf' => '52998224725']);

        $duplicataPendente = PreCadastro::factory()->create([
            'membro_id' => null,
            'status' => StatusPreCadastro::Pendente,
            'cpf' => '52998224725',
        ]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])
            ->assertSuccessful();

        $duplicataPendente = $duplicataPendente->fresh();

        $this->assertSame(StatusPreCadastro::Recusado, $duplicataPendente?->status);
        $this->assertNull($duplicataPendente?->motivo_recusa);
        $this->assertSame(0, PreCadastro::query()->pendentes()->count());
    }

    public function test_pre_cadastro_de_outra_pessoa_nao_e_afetado(): void
    {
        $membro = Membro::factory()->create(['cpf' => '52998224725']);

        $deOutraPessoa = PreCadastro::factory()->create([
            'membro_id' => null,
            'cpf' => '11144477735',
            'nome' => 'Outra Pessoa',
        ]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])
            ->assertSuccessful();

        $this->assertSame('Outra Pessoa', $deOutraPessoa->fresh()?->nome);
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
