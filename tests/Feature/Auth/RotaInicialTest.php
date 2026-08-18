<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A rota `/` deixou de servir uma landing.
 *
 * O IBPaz e um sistema interno: ninguem chega nele por busca, chega pelo link.
 * Uma landing seria uma tela a mais para manter sem servir a ninguem.
 */
class RotaInicialTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitante_e_mandado_para_o_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_usuario_autenticado_e_mandado_para_o_dashboard(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)->get('/')->assertRedirect(route('dashboard'));
    }

    /**
     * O cadastro publico foi desligado: usuario no IBPaz nasce pelo modulo de
     * Usuarios, com papel e congregacao definidos por quem administra. Este
     * teste existe para que religar `Features::registration()` sem querer
     * quebre a suite em vez de reabrir a porta em silencio.
     */
    public function test_a_rota_de_cadastro_nao_existe_mais(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }
}
