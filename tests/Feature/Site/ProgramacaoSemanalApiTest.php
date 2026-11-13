<?php

namespace Tests\Feature\Site;

use App\Enums\TipoProgramacao;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\Programacao;
use App\Models\ProgramacaoSerie;
use App\Models\SiteToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ProgramacaoSemanalApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/site/v1/programacao-semanal';

    private string $token;

    private Congregacao $sede;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-15 15:00:00');
        $this->token = SiteToken::gerar('Site de teste')['texto'];
        $this->sede = Congregacao::factory()->sede()->create();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  list<string>  $visibilidades  uma ocorrencia por item, a partir de amanha
     */
    private function serie(string $titulo, array $extra = [], array $visibilidades = ['publica'], ?Congregacao $congregacao = null): ProgramacaoSerie
    {
        $congregacao ??= $this->sede;
        $serie = ProgramacaoSerie::create([
            'congregacao_id' => $congregacao->id, 'titulo' => $titulo, 'tipo' => TipoProgramacao::Culto,
            'frequencia' => 'semanal', 'dia_semana' => 0, 'hora_inicio' => '19:00',
            'inicio' => '2026-01-01', ...$extra,
        ]);

        foreach ($visibilidades as $i => $visibilidade) {
            Programacao::factory()->em(now('America/Cuiaba')->addDays($i + 1)->toDateString())->create([
                'congregacao_id' => $congregacao->id, 'titulo' => $titulo, 'serie_id' => $serie->id, 'visibilidade' => $visibilidade,
            ]);
        }

        return $serie;
    }

    private function buscar(): TestResponse
    {
        return $this->withToken($this->token)->getJson(self::URL);
    }

    public function test_monta_a_grade_com_o_envelope(): void
    {
        $dep = Departamento::factory()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Louvor']);
        $this->serie('Culto', ['dia_semana' => 0, 'hora_inicio' => '18:00:00', 'hora_fim' => '20:00', 'departamento_id' => $dep->id]);
        $this->serie('Jovens', ['frequencia' => 'quinzenal', 'dia_semana' => 6]);
        $this->serie('DEJOCA', ['frequencia' => 'mensal', 'dia_semana' => 5, 'semana_do_mes' => 1, 'hora_inicio' => '20:00']);
        $this->serie('DEJOCA', ['frequencia' => 'mensal', 'dia_semana' => 5, 'semana_do_mes' => 3, 'hora_inicio' => '20:00']);

        $r = $this->buscar()->assertOk();

        $r->assertJsonPath('data.semanal.0.dia_semana_rotulo', 'Domingo');
        $r->assertJsonPath('data.semanal.0.itens.0.titulo', 'Culto');
        $r->assertJsonPath('data.semanal.0.itens.0.hora_inicio', '18:00');
        $r->assertJsonPath('data.semanal.0.itens.0.hora_fim', '20:00');
        $r->assertJsonPath('data.semanal.0.itens.0.ministerio', ['id' => $dep->id, 'nome' => 'Louvor']);
        $r->assertJsonPath('data.quinzenal.0.titulo', 'Jovens');
        $r->assertJsonCount(1, 'data.mensal');
        $r->assertJsonPath('data.mensal.0.rotulo', '1ª e 3ª sexta-feira');
        $r->assertJsonPath('data.atualizado_em', now('America/Cuiaba')->toIso8601String());
    }

    public function test_serie_inativa_ou_sem_ocorrencia_publica_nao_aparece(): void
    {
        $this->serie('Publica');
        $this->serie('Inativa', ['ativa' => false]);
        $this->serie('Interna', [], ['interna', 'interna']);
        $this->serie('Lideranca', [], ['lideranca']);
        $this->serie('Sem ocorrencia', [], []);

        $r = $this->buscar()->assertOk();

        $r->assertJsonCount(1, 'data.semanal.0.itens');
        $r->assertJsonPath('data.semanal.0.itens.0.titulo', 'Publica');
    }

    public function test_ocorrencia_publica_fora_dos_60_dias_nao_conta(): void
    {
        $serie = $this->serie('Longe', [], []);
        Programacao::factory()->em(now('America/Cuiaba')->addDays(90)->toDateString())->create([
            'congregacao_id' => $this->sede->id, 'serie_id' => $serie->id, 'visibilidade' => 'publica',
        ]);

        $this->buscar()->assertOk()->assertJsonCount(0, 'data.semanal');
    }

    public function test_so_da_congregacao_e_atualizado_em_nulo_sem_series(): void
    {
        $this->serie('Da filial', [], ['publica'], Congregacao::factory()->create());

        $r = $this->buscar()->assertOk();

        $r->assertJsonPath('data.semanal', []);
        $r->assertJsonPath('data.quinzenal', []);
        $r->assertJsonPath('data.mensal', []);
        $r->assertJsonPath('data.atualizado_em', null);
    }

    public function test_exige_token(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }
}
