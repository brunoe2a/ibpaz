<?php

namespace Tests\Feature\Site;

use App\Models\Congregacao;
use App\Models\SiteToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * No modo proxy recomendado, todas as visitas do site chegam do mesmo IP (o servidor
 * do site). O limite por IP derrubaria o site num pico; com token, o limite e do token.
 */
class LimiteDaApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/site/v1/congregacoes';

    public function test_sem_token_o_mesmo_ip_para_na_61a_requisicao(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->getJson(self::URL)->assertUnauthorized();
        }

        $this->getJson(self::URL)
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertExactJson(['message' => 'Muitas requisições. Tente de novo em instantes.']);
    }

    public function test_token_inventado_a_cada_requisicao_cai_no_limite_por_ip(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->withToken('inventado-'.Str::random(32))->getJson(self::URL)->assertUnauthorized();
        }

        $this->withToken('inventado-'.Str::random(32))->getJson(self::URL)->assertTooManyRequests();
    }

    public function test_token_revogado_tambem_cai_no_limite_por_ip(): void
    {
        $gerado = SiteToken::gerar('Site antigo');
        $gerado['token']->revogar();

        for ($i = 1; $i <= 60; $i++) {
            $this->withToken($gerado['texto'])->getJson(self::URL)->assertUnauthorized();
        }

        $this->withToken($gerado['texto'])->getJson(self::URL)->assertTooManyRequests();
    }

    public function test_com_token_o_mesmo_ip_passa_de_130_requisicoes(): void
    {
        Congregacao::factory()->sede()->create();
        $token = SiteToken::gerar('Site de teste')['texto'];

        for ($i = 1; $i <= 130; $i++) {
            $this->withToken($token)->getJson(self::URL)->assertOk();
        }
    }

    public function test_imagens_tem_limite_proprio_e_nao_gastam_o_da_api(): void
    {
        for ($i = 1; $i <= 130; $i++) {
            $this->get('/api/site/v1/imagens/'.Str::uuid())->assertNotFound();
        }

        // A cota da API (sem token, 60 por minuto) continua inteira.
        $this->getJson(self::URL)->assertUnauthorized();
    }
}
