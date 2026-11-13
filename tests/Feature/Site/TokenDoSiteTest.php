<?php

namespace Tests\Feature\Site;

use App\Models\Congregacao;
use App\Models\SiteToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class TokenDoSiteTest extends TestCase
{
    use RefreshDatabase;

    private const ROTA = '/api/site/v1/congregacoes';

    public function test_sem_token_ou_com_token_invalido_responde_401_em_json(): void
    {
        $this->getJson(self::ROTA)
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Token de acesso ausente ou inválido.');

        $this->withToken('xyz')->getJson(self::ROTA)->assertUnauthorized();
    }

    public function test_token_valido_libera_e_marca_ultimo_uso(): void
    {
        Congregacao::factory()->sede()->create();
        ['token' => $modelo, 'texto' => $texto] = SiteToken::gerar('Site KingHost');

        $this->assertNull($modelo->ultimo_uso_em);

        $this->withToken($texto)->getJson(self::ROTA)->assertOk();

        $this->assertNotNull($modelo->fresh()->ultimo_uso_em);
    }

    public function test_ultimo_uso_nao_e_regravado_dentro_de_um_minuto(): void
    {
        Congregacao::factory()->sede()->create();
        ['token' => $modelo, 'texto' => $texto] = SiteToken::gerar('Site');

        $this->withToken($texto)->getJson(self::ROTA)->assertOk();
        $primeiro = $modelo->fresh()->ultimo_uso_em;

        $this->travel(30)->seconds();
        $this->withToken($texto)->getJson(self::ROTA)->assertOk();

        $this->assertTrue($primeiro->equalTo($modelo->fresh()->ultimo_uso_em));
    }

    public function test_token_revogado_responde_401(): void
    {
        ['token' => $modelo, 'texto' => $texto] = SiteToken::gerar('Site');
        $modelo->revogar();

        $this->withToken($texto)->getJson(self::ROTA)->assertUnauthorized();
    }

    public function test_token_na_query_string_nao_vale(): void
    {
        $texto = SiteToken::gerar('Site')['texto'];

        $this->getJson(self::ROTA.'?token='.$texto)->assertUnauthorized();
    }

    public function test_token_com_espaco_sobrando_nao_vale(): void
    {
        $texto = SiteToken::gerar('Site')['texto'];

        $this->withHeader('Authorization', 'Bearer '.$texto.' x')->getJson(self::ROTA)->assertUnauthorized();
    }

    public function test_banco_guarda_so_o_hash(): void
    {
        $texto = SiteToken::gerar('Site')['texto'];

        $this->assertSame(48, strlen($texto));
        $this->assertDatabaseMissing('site_tokens', ['token_hash' => $texto]);
        $this->assertDatabaseHas('site_tokens', ['token_hash' => hash('sha256', $texto)]);
    }

    public function test_preflight_cors_aceita_o_header_authorization(): void
    {
        config(['cors.allowed_origins' => ['https://ibpaz.kinghost.net']]);

        $resposta = $this->call('OPTIONS', self::ROTA, server: [
            'HTTP_ORIGIN' => 'https://ibpaz.kinghost.net',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization',
        ]);

        $resposta->assertNoContent();
        $this->assertStringContainsString(
            'authorization',
            strtolower((string) $resposta->headers->get('Access-Control-Allow-Headers')),
        );
    }

    public function test_comando_gera_token_e_mostra_uma_vez(): void
    {
        $this->artisan('ibpaz:site-token', ['nome' => 'Site'])
            ->expectsOutputToContain('guarde')
            ->assertSuccessful();

        $this->assertDatabaseCount('site_tokens', 1);
    }

    public function test_hash_nao_vai_para_o_log_de_atividades(): void
    {
        $texto = SiteToken::gerar('Site')['texto'];

        $this->assertGreaterThan(0, Activity::query()->where('log_name', 'site')->count());

        $registros = json_encode(Activity::query()->where('log_name', 'site')->get()->toArray());
        $this->assertStringNotContainsString($texto, (string) $registros);
        $this->assertStringNotContainsString(hash('sha256', $texto), (string) $registros);
    }
}
