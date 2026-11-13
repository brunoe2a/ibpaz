<?php

namespace Tests\Feature\Site;

use App\Enums\TipoProgramacao;
use App\Models\Congregacao;
use App\Models\Programacao;
use App\Models\ProgramacaoSerie;
use App\Models\SiteToken;
use App\Services\GerarOcorrencias;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

/**
 * A serie guarda a propria visibilidade: sem isso, o gerador de ocorrencias criava as
 * datas novas como publicas, e uma serie interna voltava a aparecer no site quando o
 * horizonte de 12 meses avancava.
 */
class SerieInternaTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-02 12:00:00');
        $this->sede = Congregacao::factory()->sede()->create();
        $this->token = SiteToken::gerar('Site de teste')['texto'];
    }

    /** @param array<string, mixed> $atributos */
    private function serie(array $atributos = []): ProgramacaoSerie
    {
        return ProgramacaoSerie::create([
            'congregacao_id' => $this->sede->id, 'titulo' => 'Reunião de obreiros',
            'tipo' => TipoProgramacao::Culto, 'frequencia' => 'semanal', 'dia_semana' => 0,
            'hora_inicio' => '19:00', 'inicio' => '2026-11-02', ...$atributos,
        ]);
    }

    private function semNadaNoSite(): void
    {
        $this->withToken($this->token)->getJson('/api/site/v1/agenda')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withToken($this->token)->getJson('/api/site/v1/programacao-semanal')
            ->assertOk()
            ->assertJsonCount(0, 'data.semanal');
    }

    public function test_serie_nasce_publica_e_gera_ocorrencias_publicas(): void
    {
        $serie = $this->serie();
        app(GerarOcorrencias::class)->gerar($serie);

        $this->assertSame('publica', $serie->fresh()->visibilidade);
        $this->assertSame(0, $serie->ocorrencias()->where('visibilidade', '!=', 'publica')->count());
    }

    public function test_serie_interna_criada_pela_tela_so_gera_ocorrencias_internas(): void
    {
        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]))
            ->post(route('agenda.series.store'), [
                'congregacao_id' => $this->sede->id, 'titulo' => 'Reunião de obreiros', 'tipo' => 'culto',
                'frequencia' => 'semanal', 'dia_semana' => '0', 'hora_inicio' => '19:00',
                'inicio' => '2026-11-02', 'visibilidade' => 'interna',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $serie = ProgramacaoSerie::query()->firstOrFail();
        $this->assertSame('interna', $serie->visibilidade);
        $this->assertGreaterThan(50, $serie->ocorrencias()->count());
        $this->assertSame(0, $serie->ocorrencias()->where('visibilidade', '!=', 'interna')->count());

        $this->semNadaNoSite();
    }

    public function test_visibilidade_da_serie_aceita_so_os_tres_valores(): void
    {
        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]))
            ->post(route('agenda.series.store'), [
                'congregacao_id' => $this->sede->id, 'titulo' => 'Culto', 'tipo' => 'culto',
                'frequencia' => 'semanal', 'dia_semana' => '0', 'inicio' => '2026-11-02',
                'visibilidade' => 'todo-mundo',
            ])
            ->assertSessionHasErrors('visibilidade');

        $this->assertSame(0, ProgramacaoSerie::query()->count());
    }

    public function test_gerador_estende_serie_interna_sem_criar_data_publica(): void
    {
        $serie = $this->serie(['visibilidade' => 'interna']);
        app(GerarOcorrencias::class)->gerar($serie);

        // Passado o horizonte original, o agendador cria as datas novas.
        $this->travelTo('2027-11-20 12:00:00');
        $this->artisan('ibpaz:estender-agenda')->assertSuccessful();

        $novas = $serie->ocorrencias()->where('data_inicio', '>=', '2027-11-20')->count();
        $this->assertGreaterThan(0, $novas);
        $this->assertSame(0, $serie->ocorrencias()->where('visibilidade', 'publica')->count());

        $this->semNadaNoSite();
    }

    public function test_esta_e_as_proximas_interna_atualiza_a_serie_e_o_que_o_gerador_cria_depois(): void
    {
        $serie = $this->serie();
        app(GerarOcorrencias::class)->gerar($serie);
        $primeira = $serie->ocorrencias()->orderBy('data_inicio')->firstOrFail();

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]))
            ->put(route('calendario.update', $primeira), [
                'alcance' => 'proximas', 'congregacao_id' => $this->sede->id, 'titulo' => 'Reunião de obreiros',
                'tipo' => 'culto', 'data_programacao' => $primeira->data_inicio->toDateString(),
                'hora_inicio' => '19:00', 'visibilidade' => 'interna',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('interna', $serie->fresh()->visibilidade);

        $this->travelTo('2027-11-20 12:00:00');
        $this->artisan('ibpaz:estender-agenda')->assertSuccessful();

        $this->assertGreaterThan(0, $serie->ocorrencias()->where('data_inicio', '>=', '2027-11-20')->count());
        $this->assertSame(0, $serie->ocorrencias()->where('visibilidade', 'publica')->count());

        $this->semNadaNoSite();
    }

    public function test_esta_e_as_proximas_sem_visibilidade_nao_mexe_na_serie(): void
    {
        $serie = $this->serie(['visibilidade' => 'lideranca']);
        app(GerarOcorrencias::class)->gerar($serie);
        $primeira = $serie->ocorrencias()->orderBy('data_inicio')->firstOrFail();

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]))
            ->put(route('calendario.update', $primeira), [
                'alcance' => 'proximas', 'congregacao_id' => $this->sede->id, 'titulo' => 'Novo título',
                'tipo' => 'culto', 'data_programacao' => $primeira->data_inicio->toDateString(),
                'hora_inicio' => '19:00',
            ])
            ->assertRedirect();

        $this->assertSame('lideranca', $serie->fresh()->visibilidade);
        $this->assertSame('Novo título', $serie->fresh()->titulo);
    }

    public function test_migration_preenche_a_serie_com_a_visibilidade_da_ocorrencia_mais_recente(): void
    {
        $semOcorrencia = $this->serie(['titulo' => 'Sem datas']);
        $interna = $this->serie(['titulo' => 'Interna']);
        foreach (['2026-11-08' => 'publica', '2026-11-15' => 'interna'] as $data => $visibilidade) {
            Programacao::factory()->em($data)->create([
                'congregacao_id' => $this->sede->id, 'serie_id' => $interna->id, 'visibilidade' => $visibilidade,
            ]);
        }

        // Volta ao estado de antes da migration e roda o preenchimento de novo.
        DB::table('programacao_series')->update(['visibilidade' => 'publica']);
        $migration = require database_path('migrations/2026_11_13_000300_add_visibilidade_a_programacao_series.php');
        $migration->preencher();

        $this->assertSame('interna', $interna->fresh()->visibilidade);
        $this->assertSame('publica', $semOcorrencia->fresh()->visibilidade);
    }
}
