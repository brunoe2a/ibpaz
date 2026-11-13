<?php

namespace Tests\Feature\Site;

use App\Http\Middleware\ResolverCongregacaoDoSite;
use App\Models\Congregacao;
use App\Models\SiteToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FundacaoDaApiTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = SiteToken::gerar('Site de teste')['texto'];
    }

    public function test_lista_so_congregacoes_ativas(): void
    {
        Congregacao::factory()->sede()->create();
        Congregacao::factory()->create(['ativa' => false]);

        $this->withToken($this->token)
            ->getJson('/api/site/v1/congregacoes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tipo', 'sede')
            ->assertJsonStructure(['data' => [['id', 'nome', 'tipo', 'cidade', 'estado']]]);
    }

    public function test_resposta_tem_cache_privado_e_noindex_e_nao_abre_sessao(): void
    {
        Congregacao::factory()->sede()->create();

        $this->withToken($this->token)
            ->getJson('/api/site/v1/congregacoes')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=300, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertCookieMissing(config('session.cookie'));
    }

    public function test_cors_libera_so_a_origem_do_site(): void
    {
        config(['cors.allowed_origins' => ['https://ibpaz.kinghost.net']]);

        $this->withToken($this->token)
            ->withHeader('Origin', 'https://ibpaz.kinghost.net')
            ->getJson('/api/site/v1/congregacoes')
            ->assertHeader('Access-Control-Allow-Origin', 'https://ibpaz.kinghost.net');

        $this->withToken($this->token)
            ->withHeader('Origin', 'https://outro.com')
            ->getJson('/api/site/v1/congregacoes')
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_congregacao_invalida_responde_404_em_json(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        $inativa = Congregacao::factory()->create(['ativa' => false]);

        Route::middleware(['site.token', 'site.congregacao'])
            ->get('/api/site/v1/_teste', fn (Request $r) => ['id' => ResolverCongregacaoDoSite::da($r)->id]);

        foreach (['abc', '-1', (string) $inativa->id, '1.5', '99999'] as $valor) {
            $this->withToken($this->token)
                ->getJson('/api/site/v1/_teste?congregacao='.$valor)
                ->assertNotFound()
                ->assertJsonStructure(['message']);
        }

        $this->withToken($this->token)
            ->getJson('/api/site/v1/_teste')
            ->assertOk()
            ->assertJsonPath('id', $sede->id);
    }

    public function test_congregacao_ativa_informada_e_resolvida(): void
    {
        Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();

        Route::middleware(['site.token', 'site.congregacao'])
            ->get('/api/site/v1/_teste', fn (Request $r) => ['id' => ResolverCongregacaoDoSite::da($r)->id]);

        $this->withToken($this->token)
            ->getJson('/api/site/v1/_teste?congregacao='.$filial->id)
            ->assertOk()
            ->assertJsonPath('id', $filial->id);
    }
}
