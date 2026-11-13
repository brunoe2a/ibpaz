<?php

namespace Tests\Feature\Site;

use App\Enums\StatusEvento;
use App\Enums\TipoProgramacao;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\Evento;
use App\Models\Programacao;
use App\Models\SiteToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AgendaApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/site/v1/agenda';

    private string $token;

    private Congregacao $sede;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-14 12:00:00');
        $this->token = SiteToken::gerar('Site de teste')['texto'];
        $this->sede = Congregacao::factory()->sede()->create();
    }

    /** @param array<string, mixed> $extra */
    private function programacao(string $titulo, string $data, array $extra = [], ?Congregacao $congregacao = null): Programacao
    {
        return Programacao::factory()->create([
            'congregacao_id' => ($congregacao ?? $this->sede)->id,
            'titulo' => $titulo,
            'data_inicio' => $data,
            'visibilidade' => 'publica',
            ...$extra,
        ]);
    }

    private function buscar(string $query = ''): TestResponse
    {
        return $this->withToken($this->token)->getJson(self::URL.$query);
    }

    public function test_lista_so_programacao_publica_no_intervalo(): void
    {
        $this->programacao('Culto de domingo', '2026-11-15');
        $this->programacao('Passado', '2026-11-10');
        $this->programacao('Longe', '2027-03-01');
        $this->programacao('Interna', '2026-11-16', ['visibilidade' => 'interna']);
        $this->programacao('Da filial', '2026-11-16', [], Congregacao::factory()->create());
        $this->programacao('Em curso', '2026-11-12', ['data_fim' => '2026-11-16']);

        $r = $this->buscar()->assertOk();

        $this->assertSame(['Em curso', 'Culto de domingo'], $r->json('data.*.titulo'));
        $r->assertJsonStructure(['data' => [['id', 'titulo', 'tipo', 'tipo_rotulo', 'data', 'inicio', 'fim', 'hora_inicio', 'hora_fim', 'ministerio', 'local', 'endereco', 'descricao', 'inscricao_url']]]);
        $this->assertArrayNotHasKey('cor', $r->json('data.0'));
        $this->assertArrayNotHasKey('serie_id', $r->json('data.0'));
    }

    public function test_programacao_interna_nunca_aparece_na_lista_nem_no_detalhe(): void
    {
        $interna = $this->programacao('Gabinete', '2026-11-16', ['visibilidade' => 'interna']);

        $this->buscar()->assertOk()->assertJsonCount(0, 'data');
        $this->withToken($this->token)->getJson(self::URL.'/'.$interna->id)->assertNotFound();
    }

    public function test_detalhe_de_outra_congregacao_da_404(): void
    {
        $filial = Congregacao::factory()->create();
        $outra = $this->programacao('Da filial', '2026-11-16', [], $filial);
        $propria = $this->programacao('Da sede', '2026-11-16', ['hora_fim' => '21:00']);

        $this->withToken($this->token)->getJson(self::URL.'/'.$outra->id)->assertNotFound();
        $this->withToken($this->token)->getJson(self::URL.'/'.$propria->id.'?congregacao='.$filial->id)->assertNotFound();
        $this->withToken($this->token)->getJson(self::URL.'/'.$propria->id)
            ->assertOk()
            ->assertJsonPath('data.titulo', 'Da sede')
            ->assertJsonPath('data.hora_fim', '21:00');
        $this->withToken($this->token)->getJson(self::URL.'/abc')->assertNotFound();
    }

    public function test_filtra_por_tipo_e_ministerio(): void
    {
        $dep = Departamento::factory()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Jovens']);
        $outro = Departamento::factory()->create(['congregacao_id' => $this->sede->id]);
        $this->programacao('Culto', '2026-11-15');
        $this->programacao('Ensaio dos jovens', '2026-11-16', ['tipo' => TipoProgramacao::Ensaio, 'departamento_id' => $dep->id]);
        $this->programacao('Reuniao de outro', '2026-11-17', ['tipo' => TipoProgramacao::Reuniao, 'departamento_id' => $outro->id]);

        $porTipo = $this->buscar('?tipo=ensaio')->assertOk();
        $this->assertSame(['Ensaio dos jovens'], $porTipo->json('data.*.titulo'));
        $porTipo->assertJsonPath('data.0.tipo_rotulo', 'Ensaio');
        $porTipo->assertJsonPath('data.0.ministerio.nome', 'Jovens');

        $this->assertSame(['Ensaio dos jovens'], $this->buscar('?ministerio='.$dep->id)->json('data.*.titulo'));
        $this->assertNull($this->buscar('?tipo=culto')->json('data.0.ministerio'));
    }

    public function test_inicio_e_fim_saem_com_fuso_de_cuiaba(): void
    {
        $this->programacao('Vigilia', '2026-11-14', ['hora_inicio' => '19:30', 'hora_fim' => '22:00', 'data_fim' => '2026-11-15']);
        $this->programacao('Sem hora', '2026-11-16', ['hora_inicio' => null, 'hora_fim' => null]);

        $r = $this->buscar()->assertOk();

        $r->assertJsonPath('data.0.data', '2026-11-14');
        $r->assertJsonPath('data.0.inicio', '2026-11-14T19:30:00-04:00');
        $r->assertJsonPath('data.0.fim', '2026-11-15T22:00:00-04:00');
        $r->assertJsonPath('data.0.hora_inicio', '19:30');
        $r->assertJsonPath('data.1.inicio', '2026-11-16T00:00:00-04:00');
        $r->assertJsonPath('data.1.fim', null);
        $r->assertJsonPath('data.1.hora_inicio', null);
        $r->assertJsonPath('data.1.hora_fim', null);
    }

    public function test_programacao_que_passa_da_meia_noite_termina_no_dia_seguinte(): void
    {
        $this->programacao('Vigília', '2026-11-20', ['hora_inicio' => '22:00', 'hora_fim' => '02:00']);

        $this->buscar()->assertOk()
            ->assertJsonPath('data.0.inicio', '2026-11-20T22:00:00-04:00')
            ->assertJsonPath('data.0.fim', '2026-11-21T02:00:00-04:00')
            ->assertJsonPath('data.0.hora_fim', '02:00');
    }

    public function test_detalhe_inexistente_responde_em_portugues_sem_nome_de_classe(): void
    {
        $r = $this->withToken($this->token)->getJson(self::URL.'/987654')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Registro não encontrado.']);

        $this->assertStringNotContainsString('App\Models', (string) $r->getContent());
        $this->assertStringNotContainsString('App\\Models', (string) $r->getContent());
    }

    public function test_erros_da_api_saem_em_json_e_em_portugues(): void
    {
        $this->withToken($this->token)->getJson('/api/site/v1/nao-existe')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Registro não encontrado.']);

        $this->withToken($this->token)->postJson(self::URL)
            ->assertStatus(405)
            ->assertExactJson(['message' => 'Método não permitido.']);

        // Congregacao invalida mantem a mensagem propria, que ja e em portugues.
        $this->buscar('?congregacao=999999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Congregação não encontrada.']);
    }

    public function test_intervalo_invalido_ou_maior_que_120_dias_da_422(): void
    {
        $this->buscar('?inicio=2026-13-40')->assertStatus(422)->assertJsonValidationErrors('inicio');
        $this->buscar('?inicio=2026-11-20&fim=2026-11-10')->assertStatus(422)->assertJsonValidationErrors('fim');
        $r = $this->buscar('?inicio=2026-01-01&fim=2027-02-05')->assertStatus(422)->assertJsonValidationErrors('fim');
        $this->assertStringContainsString('120', $r->json('errors.fim.0'));
        $this->buscar('?tipo=xyz')->assertStatus(422)->assertJsonValidationErrors('tipo');
        $this->buscar('?ministerio=abc')->assertStatus(422)->assertJsonValidationErrors('ministerio');
        $this->buscar('?inicio=2026-01-01&fim=2026-04-30')->assertOk();
    }

    public function test_corpo_da_requisicao_nao_encobre_o_intervalo_da_query(): void
    {
        $this->withToken($this->token)
            ->json('GET', self::URL.'?inicio=2026-01-01&fim=2026-12-31', ['inicio' => '2026-01-01', 'fim' => '2026-01-10'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fim');
    }

    public function test_id_gigante_no_detalhe_da_404_em_json(): void
    {
        $this->withToken($this->token)->getJson(self::URL.'/99999999999999999999')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_inscricao_url_so_com_evento_de_inscricao_publica_aberta(): void
    {
        $aberto = Evento::factory()->create(['congregacao_id' => $this->sede->id, 'inscricao_publica' => true, 'status' => StatusEvento::InscricoesAbertas]);
        $planejamento = Evento::factory()->create(['congregacao_id' => $this->sede->id, 'inscricao_publica' => true, 'status' => StatusEvento::Planejamento]);
        $fechado = Evento::factory()->create(['congregacao_id' => $this->sede->id, 'inscricao_publica' => false, 'status' => StatusEvento::InscricoesAbertas]);
        $this->programacao('Aberto', '2026-11-15', ['evento_id' => $aberto->id]);
        $this->programacao('Planejamento', '2026-11-16', ['evento_id' => $planejamento->id]);
        $this->programacao('Privado', '2026-11-17', ['evento_id' => $fechado->id]);
        $this->programacao('Sem evento', '2026-11-18');

        $r = $this->buscar()->assertOk();

        $this->assertNotNull($aberto->fresh()->slug);
        $r->assertJsonPath('data.0.inscricao_url', route('inscricao-evento.evento', $aberto->fresh()->slug));
        $r->assertJsonPath('data.1.inscricao_url', null);
        $r->assertJsonPath('data.2.inscricao_url', null);
        $r->assertJsonPath('data.3.inscricao_url', null);
    }

    public function test_filtro_de_data_compara_a_coluna_sem_funcao(): void
    {
        $this->programacao('Culto', '2026-11-15');
        $consultas = [];
        DB::listen(function ($q) use (&$consultas): void {
            if (str_contains($q->sql, 'from "programacoes"')) {
                $consultas[] = $q->sql;
            }
        });

        $this->buscar()->assertOk()->assertJsonCount(1, 'data');

        // As pontas do intervalo continuam dentro (comparacao de data, nao de texto).
        $this->programacao('Na ponta final', '2026-11-20');
        $this->programacao('Começou antes e termina na ponta inicial', '2026-11-10', ['data_fim' => '2026-11-15']);
        $this->programacao('Fora', '2026-11-21');
        $this->assertSame(
            ['Começou antes e termina na ponta inicial', 'Culto', 'Na ponta final'],
            $this->buscar('?inicio=2026-11-15&fim=2026-11-20')->assertOk()->json('data.*.titulo'),
        );

        $this->assertNotEmpty($consultas);
        foreach ($consultas as $sql) {
            // `whereDate` vira strftime(...) no SQLite e date(...) no MySQL: funcao na
            // coluna `date` impede o uso do indice.
            $this->assertStringNotContainsString('strftime', $sql);
        }
    }

    public function test_lista_sem_n_mais_1(): void
    {
        $dep = Departamento::factory()->create(['congregacao_id' => $this->sede->id]);
        $evento = Evento::factory()->create(['congregacao_id' => $this->sede->id, 'inscricao_publica' => true]);
        foreach (range(15, 20) as $dia) {
            $this->programacao("P{$dia}", "2026-11-{$dia}", ['departamento_id' => $dep->id, 'evento_id' => $evento->id]);
        }

        DB::enableQueryLog();
        $this->buscar()->assertOk()->assertJsonCount(6, 'data');
        $this->assertLessThanOrEqual(12, count(DB::getQueryLog()));
    }
}
