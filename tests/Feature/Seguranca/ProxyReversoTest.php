<?php

namespace Tests\Feature\Seguranca;

use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

/**
 * Confianca no proxy reverso (Traefik/EasyPanel).
 *
 * Em producao o Traefik termina o TLS e fala com o container em HTTP puro,
 * sinalizando o esquema original no `X-Forwarded-Proto`. Sem confiar no proxy,
 * o Laravel enxerga a requisicao como insegura e gera todas as URLs em
 * `http://` — inclusive as dos assets. Como a CSP trata `'self'` incluindo o
 * esquema, o browser bloqueia os proprios arquivos do build e a tela sobe sem
 * fonte e sem estilo. Foi o que aconteceu no deploy de 2026-08-18.
 */
class ProxyReversoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_requisicao_atras_do_proxy_e_tratada_como_https(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $resposta = $this->actingAs($pastor)
            ->withHeader('X-Forwarded-Proto', 'https')
            ->get('http://ibpaz.e2adigital.com/dashboard');

        $resposta->assertOk();

        // O HSTS so sai quando `$request->secure()` e verdadeiro — e a prova
        // de que o cabecalho do proxy foi respeitado.
        $resposta->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_as_urls_geradas_atras_do_proxy_saem_em_https(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $this->actingAs($pastor)
            ->withHeader('X-Forwarded-Proto', 'https')
            ->get('http://ibpaz.e2adigital.com/dashboard')
            ->assertOk();

        // `asset()` e o Vite usam o esquema da requisicao corrente, nao o APP_URL.
        $this->assertStringStartsWith('https://', URL::current());
        $this->assertStringStartsWith('https://', asset('build/exemplo.js'));
    }

    public function test_a_csp_manda_o_browser_promover_o_que_sobrou_para_https(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $csp = (string) $this->actingAs($pastor)
            ->withHeader('X-Forwarded-Proto', 'https')
            ->get('http://ibpaz.e2adigital.com/dashboard')
            ->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('upgrade-insecure-requests', $csp);
    }

    /**
     * Sem o cabecalho do proxy, nada de promover a requisicao a segura — senao
     * o HSTS sairia em HTTP puro, onde ele nao e valido.
     */
    public function test_sem_o_cabecalho_do_proxy_a_requisicao_continua_insegura(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $this->actingAs($pastor)
            ->get('http://ibpaz.e2adigital.com/dashboard')
            ->assertHeaderMissing('Strict-Transport-Security');
    }
}
