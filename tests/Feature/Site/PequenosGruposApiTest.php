<?php

namespace Tests\Feature\Site;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PequenoGrupo;
use App\Models\PgLider;
use App\Models\PgRede;
use App\Models\SiteConfiguracao;
use App\Models\SiteToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PequenosGruposApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/site/v1/pequenos-grupos';

    private string $token;

    private Congregacao $sede;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-15 15:00:00');
        $this->token = SiteToken::gerar('Site de teste')['texto'];
        $this->sede = Congregacao::factory()->sede()->create();
    }

    /** @param array<string, mixed> $extra */
    private function grupo(string $nome, array $extra = [], ?Congregacao $congregacao = null): PequenoGrupo
    {
        $congregacao ??= $this->sede;
        $rede = PgRede::create(['congregacao_id' => $congregacao->id, 'nome' => 'Rede '.$nome]);

        return PequenoGrupo::query()->create([
            'congregacao_id' => $congregacao->id,
            'regiao_id' => $rede->regioes()->create(['nome' => 'Norte'])->id,
            'nome' => $nome,
            'inicio_em' => '2026-01-01',
            'dia_semana' => 3,
            ...$extra,
        ]);
    }

    /** @param array<string, mixed> $extra */
    private function membro(string $nome, array $extra = []): Membro
    {
        return Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => $nome, 'status' => StatusMembro::Ativo,
            'forma_entrada' => FormaEntrada::CadastroInicial, ...$extra,
        ]);
    }

    private function lider(PequenoGrupo $grupo, Membro $membro, string $papel = 'lider', string $inicio = '2026-01-01', ?string $fim = null): void
    {
        PgLider::create(['pequeno_grupo_id' => $grupo->id, 'membro_id' => $membro->id, 'papel' => $papel, 'inicio' => $inicio, 'fim' => $fim]);
    }

    private function buscar(): TestResponse
    {
        return $this->withToken($this->token)->getJson(self::URL);
    }

    public function test_lista_so_pg_ativo_da_congregacao(): void
    {
        $this->grupo('Esperanca', ['dia_semana' => 3, 'horario' => '19:30:00', 'publico' => 'casais', 'bairro' => 'Centro', 'cidade' => 'Cuiaba']);
        $this->grupo('Encerrado', ['status' => 'encerrado', 'encerrado_em' => '2026-05-01']);
        $this->grupo('Multiplicado', ['status' => 'multiplicado']);
        $this->grupo('ComDataDeEncerramento', ['encerrado_em' => '2026-05-01']);
        $this->grupo('Da filial', [], Congregacao::factory()->create());

        $r = $this->buscar()->assertOk();

        $r->assertJsonCount(1, 'data.grupos');
        $r->assertJsonPath('data.grupos.0.nome', 'Esperanca');
        $r->assertJsonPath('data.grupos.0.publico', 'casais');
        $r->assertJsonPath('data.grupos.0.dia_semana', 3);
        $r->assertJsonPath('data.grupos.0.dia_semana_rotulo', 'Quarta-feira');
        $r->assertJsonPath('data.grupos.0.horario', '19:30');
        $r->assertJsonPath('data.grupos.0.bairro', 'Centro');
        $r->assertJsonPath('data.grupos.0.cidade', 'Cuiaba');
        $r->assertJsonStructure(['data' => ['coordenacao' => ['nome', 'whatsapp', 'texto'], 'grupos' => [['id', 'nome', 'publico', 'publico_rotulo', 'dia_semana', 'dia_semana_rotulo', 'horario', 'bairro', 'cidade', 'lideres']]]]);
    }

    public function test_ordena_por_dia_horario_e_nome_e_aceita_horario_nulo(): void
    {
        $this->grupo('Z', ['dia_semana' => 0, 'horario' => '09:00:00']);
        $this->grupo('B', ['dia_semana' => 6, 'horario' => '10:00:00']);
        $this->grupo('A', ['dia_semana' => 6, 'horario' => '10:00:00']);
        $this->grupo('Sem horario', ['dia_semana' => 6, 'horario' => null]);

        $r = $this->buscar()->assertOk();

        $nomes = collect($r->json('data.grupos'))->pluck('nome')->all();
        $this->assertEqualsCanonicalizing(['Z', 'A', 'B', 'Sem horario'], $nomes);
        $this->assertSame('Z', $nomes[0]);
        $this->assertSame(['A', 'B'], array_slice(array_values(array_diff($nomes, ['Z', 'Sem horario'])), 0, 2));
        $r->assertJsonPath('data.grupos.0.dia_semana_rotulo', 'Domingo');
        $r->assertJsonPath('data.grupos.1.dia_semana_rotulo', 'Sábado');
        $semHorario = collect($r->json('data.grupos'))->firstWhere('nome', 'Sem horario');
        $this->assertNull($semHorario['horario']);
    }

    public function test_nao_expoe_endereco_coordenadas_nem_anfitriao(): void
    {
        $anfitriao = $this->membro('Helena Anfitria Souza', ['celular' => '65999887766', 'telefone_residencial' => '6532221199']);
        $grupo = $this->grupo('Esperanca', [
            'endereco' => 'Rua Secreta, 1234', 'lat' => '-15.601234', 'lng' => '-56.097777',
            'anfitriao_membro_id' => $anfitriao->id,
        ]);
        $this->lider($grupo, $this->membro('Paulo Roberto Silva', ['celular' => '65988776655', 'telefone_residencial' => '6532220000']));

        $r = $this->buscar()->assertOk();

        foreach (['endereco', 'lat', 'lng', 'anfitriao_membro_id', 'anfitriao'] as $chave) {
            $r->assertJsonMissingPath('data.grupos.0.'.$chave);
        }
        foreach (['Rua Secreta', '-15.601234', '-56.097777', '65999887766', '65988776655', '6532220000', 'Helena', 'Paulo Roberto'] as $valor) {
            $r->assertDontSee($valor);
        }
        $r->assertJsonPath('data.grupos.0.lideres', ['Paulo Silva']);
    }

    public function test_lideres_so_vinculos_abertos_com_nome_curto_titular_primeiro(): void
    {
        $grupo = $this->grupo('Esperanca');
        $this->lider($grupo, $this->membro('Zeca Aparecido Lima'), 'auxiliar');
        $this->lider($grupo, $this->membro('Maria das Dores Costa'), 'lider');
        $this->lider($grupo, $this->membro('Ex Lider Antigo'), 'lider', '2025-01-01', '2026-06-01');
        $this->lider($grupo, $this->membro('Futuro Lider Novo'), 'lider', '2027-01-01');
        $this->lider($grupo, $this->membro('Agora Ate Amanha'), 'auxiliar', '2026-01-01', '2026-11-16');

        $this->buscar()->assertOk()
            ->assertJsonPath('data.grupos.0.lideres', ['Maria Costa', 'Agora Amanha', 'Zeca Lima']);
    }

    public function test_lideres_sem_nomes_duplicados(): void
    {
        $grupo = $this->grupo('Esperanca');
        $this->lider($grupo, $this->membro('Ana Maria Souza'), 'lider');
        $this->lider($grupo, $this->membro('Ana Paula Souza'), 'auxiliar');

        $this->buscar()->assertJsonPath('data.grupos.0.lideres', ['Ana Souza']);
    }

    public function test_contato_e_da_coordenacao_configurada(): void
    {
        SiteConfiguracao::create([
            'congregacao_id' => $this->sede->id, 'pg_coordenacao_nome' => 'Pr. Joao',
            'pg_coordenacao_whatsapp' => '65999998888', 'pg_texto' => 'Venha participar.',
        ]);

        $this->buscar()->assertOk()
            ->assertJsonPath('data.coordenacao', ['nome' => 'Pr. Joao', 'whatsapp' => '65999998888', 'texto' => 'Venha participar.'])
            ->assertJsonPath('data.grupos', []);
    }

    public function test_sem_configuracao_coordenacao_vem_nula(): void
    {
        $this->buscar()->assertOk()
            ->assertJsonPath('data.coordenacao', ['nome' => null, 'whatsapp' => null, 'texto' => null]);
    }

    public function test_publico_rotulo_vem_de_pequeno_grupo_publicos(): void
    {
        foreach (array_keys(PequenoGrupo::PUBLICOS) as $chave) {
            $this->grupo('PG '.$chave, ['publico' => $chave, 'dia_semana' => 1]);
        }

        $grupos = collect($this->buscar()->assertOk()->json('data.grupos'))->pluck('publico_rotulo', 'publico')->all();

        ksort($grupos);
        $esperado = PequenoGrupo::PUBLICOS;
        ksort($esperado);
        $this->assertSame($esperado, $grupos);
    }

    public function test_lider_com_membro_excluido_nao_derruba_a_listagem(): void
    {
        $grupo = $this->grupo('Esperanca');
        $removido = $this->membro('Removido Da Silva');
        $this->lider($grupo, $removido);
        $this->lider($grupo, $this->membro('Paulo Silva'), 'auxiliar');
        $removido->delete();

        $this->buscar()->assertOk()->assertJsonPath('data.grupos.0.lideres', ['Paulo Silva']);
    }

    public function test_lider_desligado_anonimizado_falecido_ou_transferido_nao_aparece(): void
    {
        $grupo = $this->grupo('Esperanca');
        $this->lider($grupo, $this->membro('Membro anonimizado #7', ['status' => StatusMembro::Desligado]));
        $this->lider($grupo, $this->membro('Fal Ecido', ['status' => StatusMembro::Falecido]));
        $this->lider($grupo, $this->membro('Trans Ferido', ['status' => StatusMembro::Transferido]));
        $this->lider($grupo, $this->membro('Inat Ivo', ['status' => StatusMembro::Inativo]), 'auxiliar');

        $r = $this->buscar()->assertOk();

        $r->assertJsonPath('data.grupos.0.lideres', ['Inat Ivo']);
        $r->assertDontSee('anonimizado');
    }

    public function test_vinculo_que_termina_hoje_em_cuiaba_ainda_aparece_com_utc_no_dia_seguinte(): void
    {
        // 02:30 UTC de 20/11 = 22:30 de 19/11 em Cuiaba.
        $this->travelTo('2026-11-20 02:30:00');
        $grupo = $this->grupo('Esperanca');
        $this->lider($grupo, $this->membro('Ana Souza'), 'lider', '2026-01-01', '2026-11-19');

        $this->buscar()->assertOk()->assertJsonPath('data.grupos.0.lideres', ['Ana Souza']);
    }

    public function test_exige_token(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }
}
