<?php

namespace Tests\Feature\Seguranca;

use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class CabecalhosDeSegurancaTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_toda_resposta_leva_os_cabecalhos_de_seguranca(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $resposta = $this->actingAs($pastor)->get(route('dashboard'));

        $resposta->assertOk();
        $resposta->assertHeader('X-Content-Type-Options', 'nosniff');
        $resposta->assertHeader('X-Frame-Options', 'DENY');
        $resposta->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString(
            'camera=()',
            (string) $resposta->headers->get('Permissions-Policy'),
        );
    }

    public function test_a_tela_de_login_tambem_e_protegida(): void
    {
        $resposta = $this->get(route('login'));

        $resposta->assertOk();
        $resposta->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_csp_bloqueia_script_de_fora_e_iframe(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $csp = (string) $this->actingAs($pastor)
            ->get(route('dashboard'))
            ->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);

        // Script so com nonce: nada de `unsafe-inline` nem `unsafe-eval`, que
        // deixariam um XSS injetado rodar normalmente.
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[^']+'/", $csp);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
    }

    public function test_o_script_inline_do_tema_recebe_o_nonce_da_requisicao(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $resposta = $this->actingAs($pastor)->get(route('dashboard'));

        preg_match("/'nonce-([^']+)'/", (string) $resposta->headers->get('Content-Security-Policy'), $achados);

        $this->assertNotEmpty($achados, 'A CSP deveria trazer um nonce.');
        $this->assertStringContainsString(
            'nonce="'.$achados[1].'"',
            $resposta->getContent() === false ? '' : $resposta->getContent(),
            'O script inline do tema precisa do mesmo nonce, senao a CSP o bloqueia.',
        );
    }

    /**
     * A CSP não pode sumir porque o Vite ficou "quente".
     *
     * A primeira versão do middleware desligava a política inteira quando o
     * arquivo `public/hot` existia. Bastava um `npm run dev` mal encerrado para
     * os testes de CSP passarem a conferir uma resposta sem cabeçalho nenhum —
     * verdes, e sem verificar nada.
     */
    public function test_csp_continua_valendo_com_o_vite_em_modo_dev(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $hot = public_path('hot');
        $existia = file_exists($hot);

        if (! $existia) {
            file_put_contents($hot, 'http://localhost:5173');
        }

        try {
            $csp = (string) $this->actingAs($pastor)
                ->get(route('dashboard'))
                ->headers->get('Content-Security-Policy');

            $this->assertStringContainsString("default-src 'self'", $csp);
            $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[^']+'/", $csp);
            $this->assertStringNotContainsString('unsafe-eval', $csp);
        } finally {
            if (! $existia) {
                @unlink($hot);
            }
        }
    }

    public function test_hsts_so_sai_em_https(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $this->actingAs($pastor)
            ->get(route('dashboard'))
            ->assertHeaderMissing('Strict-Transport-Security');

        $this->actingAs($pastor)
            ->get('https://localhost/dashboard')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }
}
