<?php

namespace Tests\Feature\Seguranca;

use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreCadastroPublicoTest extends TestCase
{
    use RefreshDatabase;

    private const CPF = '00474330192';

    private const MASCARADO = '004.743.301-92';

    private function membroCadastrado(): Membro
    {
        return Membro::factory()->for(Congregacao::factory()->sede()->create())->create([
            'cpf' => self::CPF,
            'nome' => 'Laíze Santos',
            'data_nascimento' => '1991-01-01',
            'celular' => '65996299503',
            'endereco' => 'Rua das Flores, 100',
        ]);
    }

    public function test_a_tela_inicial_e_publica(): void
    {
        $this->get(route('pre-cadastro.inicio'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('Publico/PreCadastro/Identificacao'));
    }

    public function test_membro_com_data_correta_ve_a_ficha_preenchida(): void
    {
        $this->membroCadastrado();

        $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1991-01-01',
        ])->assertRedirect(route('pre-cadastro.ficha'));

        $this->get(route('pre-cadastro.ficha'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->component('Publico/PreCadastro/Ficha')
                ->where('identificado', true)
                ->where('ficha.nome', 'Laíze Santos')
                ->where('ficha.endereco', 'Rua das Flores, 100')
            );
    }

    /**
     * O teste que sustenta o desenho inteiro do link publico.
     *
     * Data errada em CPF que existe e CPF que nao existe precisam produzir a
     * **mesma resposta**. Qualquer diferenca — status, redirect, prop, mensagem
     * de erro — vira um oraculo de quem e membro da igreja.
     */
    public function test_data_errada_e_cpf_inexistente_sao_indistinguiveis(): void
    {
        $this->membroCadastrado();

        $comDataErrada = $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1980-05-05',
        ]);

        $this->flushSession();

        // CPF valido no digito verificador que nao pertence a ninguem no banco.
        $inexistente = $this->post(route('pre-cadastro.identificar'), [
            'cpf' => '063.610.639-09',
            'data_nascimento' => '1980-05-05',
        ]);

        $this->assertSame($comDataErrada->getStatusCode(), $inexistente->getStatusCode());
        $this->assertSame(
            $comDataErrada->headers->get('Location'),
            $inexistente->headers->get('Location'),
        );
        $comDataErrada->assertSessionHasNoErrors();
        $inexistente->assertSessionHasNoErrors();
    }

    public function test_data_errada_leva_a_ficha_em_branco(): void
    {
        $this->membroCadastrado();

        $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1980-05-05',
        ]);

        $this->get(route('pre-cadastro.ficha'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('identificado', false)
                // Nenhum dado do membro vaza para a tela.
                ->where('ficha.nome', null)
                ->where('ficha.endereco', null)
                ->where('ficha.celular', null)
            );
    }

    public function test_a_resposta_nunca_contem_dado_de_terceiro(): void
    {
        $membro = $this->membroCadastrado();

        // `followingRedirects()` e um metodo do TestCase, nao da resposta — ele
        // precisa ser chamado *antes* do request para o `call()` interno seguir
        // o redirect sozinho. Encadear depois do `post()` nao compila: o
        // `TestResponse` nao tem esse metodo.
        $resposta = $this->followingRedirects()->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1980-05-05',
        ]);

        foreach ([$membro->nome, $membro->endereco, $membro->celular] as $sigilo) {
            $resposta->assertDontSee($sigilo, escape: false);
        }
    }

    public function test_proposta_pendente_tambem_serve_de_identificacao(): void
    {
        // Quem foi importado das planilhas ainda nao e membro, mas ja tem
        // ficha na fila — e precisa conseguir completar os proprios dados.
        PreCadastro::factory()->create([
            'cpf' => self::CPF,
            'nome' => 'Laíze Santos',
            'data_nascimento' => '1991-01-01',
        ]);

        $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1991-01-01',
        ]);

        $this->get(route('pre-cadastro.ficha'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('identificado', true)->where('ficha.nome', 'Laíze Santos'));
    }

    public function test_cpf_invalido_e_recusado_na_validacao(): void
    {
        // Digito verificador errado nao chega a consultar o banco — nao ha
        // informacao a proteger, so um campo mal preenchido.
        $this->post(route('pre-cadastro.identificar'), [
            'cpf' => '004.743.301-93',
            'data_nascimento' => '1991-01-01',
        ])->assertSessionHasErrors(['cpf']);
    }

    public function test_data_de_nascimento_e_obrigatoria(): void
    {
        $this->post(route('pre-cadastro.identificar'), ['cpf' => self::MASCARADO])
            ->assertSessionHasErrors(['data_nascimento']);
    }

    public function test_ficha_sem_identificacao_volta_para_o_inicio(): void
    {
        $this->get(route('pre-cadastro.ficha'))->assertRedirect(route('pre-cadastro.inicio'));
    }

    public function test_identificacao_expirada_volta_para_o_inicio(): void
    {
        $this->membroCadastrado();

        $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1991-01-01',
        ]);

        $this->travel(31)->minutes();

        $this->get(route('pre-cadastro.ficha'))->assertRedirect(route('pre-cadastro.inicio'));
    }

    public function test_rate_limit_por_cpf(): void
    {
        $this->membroCadastrado();

        for ($tentativa = 0; $tentativa < 5; $tentativa++) {
            $this->post(route('pre-cadastro.identificar'), [
                'cpf' => self::MASCARADO,
                'data_nascimento' => '1980-05-05',
            ])->assertRedirect();
        }

        $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1980-05-05',
        ])->assertStatus(429);
    }

    public function test_a_rota_publica_nao_exige_login(): void
    {
        // Regressao: o sistema e fechado e todo o resto vive sob `auth`.
        // Se alguem mover este grupo para dentro do middleware por engano,
        // o link publico morre sem ninguem perceber.
        $this->get(route('pre-cadastro.inicio'))->assertOk();
    }
}
