<?php

namespace Tests\Feature\Seguranca;

use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Support\IdentidadePublica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreCadastroPublicoTest extends TestCase
{
    use RefreshDatabase;

    private const CPF = '00474330192';

    private const MASCARADO = '004.743.301-92';

    /** CPF valido no digito verificador que nao pertence a ninguem no banco. */
    private const CPF_INEXISTENTE = '063.610.639-09';

    /** @var list<string> */
    private const CABECALHOS_DE_LIMITE = ['X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset'];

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
     * **mesma resposta** em todo canal observavel: status, redirect, o que
     * fica gravado na sessao e as props que a tela seguinte renderiza.
     * Qualquer diferenca em qualquer um desses canais vira um oraculo de
     * quem e membro da igreja — por isso a comparacao nao para no `Location`.
     */
    public function test_data_errada_e_cpf_inexistente_sao_indistinguiveis(): void
    {
        // Congela o relogio para o `expira_em` gravado nos dois casos cair no
        // mesmo segundo — sem isto a comparacao de sessao abaixo seria so
        // aproximada, dependente de quanto tempo o teste leva para rodar.
        $this->freezeTime();

        $this->membroCadastrado();

        $comDataErrada = $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1980-05-05',
        ]);
        $sessaoComDataErrada = session(IdentidadePublica::CHAVE);
        $propsComDataErrada = $this->get(route('pre-cadastro.ficha'))->inertiaProps();

        $this->flushSession();

        $inexistente = $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::CPF_INEXISTENTE,
            'data_nascimento' => '1980-05-05',
        ]);
        $sessaoInexistente = session(IdentidadePublica::CHAVE);
        $propsInexistente = $this->get(route('pre-cadastro.ficha'))->inertiaProps();

        $this->assertSame($comDataErrada->getStatusCode(), $inexistente->getStatusCode());
        $this->assertSame(
            $comDataErrada->headers->get('Location'),
            $inexistente->headers->get('Location'),
        );
        $comDataErrada->assertSessionHasNoErrors();
        $inexistente->assertSessionHasNoErrors();

        // O `cpf` e o unico campo que os dois casos digitam diferente de
        // proposito — um usa o CPF do membro, o outro um CPF que nao existe —
        // e e exatamente por isso que cada um ve de volta o que ele mesmo
        // escreveu, nunca o do outro (ver `fichaInicial()`). Tirando esse
        // campo, sessao e props precisam ser identicas byte a byte.
        $this->assertIsArray($sessaoComDataErrada);
        $this->assertIsArray($sessaoInexistente);
        unset($sessaoComDataErrada['cpf'], $sessaoInexistente['cpf']);
        $this->assertSame($sessaoComDataErrada, $sessaoInexistente);

        // A comparacao cobre o payload de props **inteiro** — nao so `ficha` e
        // `identificado` — porque um oraculo pode nascer em qualquer prop
        // compartilhada: um flash de sessao setado so quando o membro foi
        // encontrado, um `congregacao_padrao` derivado do achado, etc. Nada
        // disso aconteceria hoje, mas a Task 15 vai mexer justamente nas props
        // desta tela, e um teste que so olha duas chaves para de proteger a
        // propriedade no primeiro prop novo que vazar algo.
        unset($propsComDataErrada['ficha']['cpf'], $propsInexistente['ficha']['cpf']);
        $this->assertSame($propsComDataErrada, $propsInexistente);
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
                // O shape da ficha vazia precisa ter as mesmas chaves da
                // ficha preenchida — `congregacao_id` nao pode simplesmente
                // faltar quando nao ha identificacao.
                ->where('ficha.congregacao_id', null)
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

        // `assertDontSee` compara com o HTML cru, e o `data-page` do Inertia e
        // JSON — `json_encode` escapa nao-ASCII por padrao ('í' vira
        // 'í'), entao a string literal "Laíze Santos" nunca apareceria
        // no corpo mesmo que o nome tivesse vazado de verdade. Decodificar o
        // `data-page` (via o macro `inertiaPage()`) e varrer a arvore inteira
        // e o jeito que realmente pega o vazamento, em qualquer prop.
        $pagina = $resposta->inertiaPage();

        foreach ([$membro->nome, $membro->endereco, $membro->celular] as $sigilo) {
            $this->assertFalse(
                $this->arvoreContemTexto($pagina, $sigilo),
                "A resposta vazou o dado de terceiro \"{$sigilo}\".",
            );
        }
    }

    /**
     * Varre recursivamente um array (ou valor escalar) em busca de uma
     * substring, para nao depender de como o JSON serializou cada campo.
     */
    private function arvoreContemTexto(mixed $dados, string $agulha): bool
    {
        if (is_array($dados)) {
            foreach ($dados as $valor) {
                if ($this->arvoreContemTexto($valor, $agulha)) {
                    return true;
                }
            }

            return false;
        }

        return is_string($dados) && str_contains($dados, $agulha);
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

    /**
     * `data_nascimento` usa `date_format:Y-m-d`, nao so `date` — o controller
     * compara o valor validado com `toDateString()` usando `===`, comparacao
     * estrita sem parse. `date` sozinho aceita qualquer formato que o
     * `strtotime` entenda; sem o `date_format`, cada um destes formatos
     * passaria na validacao e falharia muda na comparacao, derrubando quem
     * digitou certo (so num formato diferente do ISO) na ficha em branco sem
     * nenhum aviso — e ainda gastando uma das cinco tentativas horarias.
     */
    public function test_data_fora_do_formato_iso_e_recusada_na_validacao(): void
    {
        $this->membroCadastrado();

        foreach (['01/01/1991', '1991/01/01', '01-01-1991', '1991-1-1'] as $formato) {
            $this->post(route('pre-cadastro.identificar'), [
                'cpf' => self::MASCARADO,
                'data_nascimento' => $formato,
            ])->assertSessionHasErrors(['data_nascimento']);
        }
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

        $this->get(route('pre-cadastro.ficha'))
            ->assertRedirect(route('pre-cadastro.inicio'))
            // Confirma que `daSessao()` realmente esqueceu a chave expirada,
            // nao so que o controller decidiu redirecionar por outro motivo.
            ->assertSessionMissing(IdentidadePublica::CHAVE);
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

        // O teto e por CPF, nao por IP: um CPF diferente do mesmo cliente
        // ainda tem cota propria. Se o limitador estivesse chaveando so por
        // IP (que tambem levou 5 hits ate aqui, dentro do teto de 10), esta
        // requisicao cairia em 429 tambem.
        $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::CPF_INEXISTENTE,
            'data_nascimento' => '1980-05-05',
        ])->assertRedirect();
    }

    /**
     * O `ThrottleRequests` do Laravel publica, por padrao, o contador restante
     * do limite mais apertado em `X-RateLimit-*` — e com o teto por CPF (5)
     * mais baixo que o teto por IP (10), e o contador do CPF que aparece.
     * Um visitante anonimo que submeta um CPF uma vez e leia um remaining
     * menor que o teto aprenderia que **outra pessoa** usou aquele CPF
     * recentemente — um canal lateral entre visitantes anonimos, no unico
     * endpoint cujo proposito inteiro e nao vazar nada. Ver
     * `EsconderCabecalhosDeLimite`.
     */
    public function test_cabecalhos_de_limite_nao_aparecem_na_resposta(): void
    {
        $this->membroCadastrado();

        $semLimite = $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1980-05-05',
        ]);

        foreach (self::CABECALHOS_DE_LIMITE as $cabecalho) {
            $semLimite->assertHeaderMissing($cabecalho);
        }

        // Esgota o teto por CPF para conferir que o 429 tambem nao carrega os
        // cabecalhos — e o caminho em que o `ThrottleRequests` lanca excecao
        // em vez de devolver uma resposta normal, e o middleware precisa
        // interceptar os dois casos.
        for ($tentativa = 0; $tentativa < 4; $tentativa++) {
            $this->post(route('pre-cadastro.identificar'), [
                'cpf' => self::MASCARADO,
                'data_nascimento' => '1980-05-05',
            ]);
        }

        $comLimiteEstourado = $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1980-05-05',
        ]);

        $comLimiteEstourado->assertStatus(429);

        foreach (self::CABECALHOS_DE_LIMITE as $cabecalho) {
            $comLimiteEstourado->assertHeaderMissing($cabecalho);
        }
    }

    public function test_a_rota_publica_nao_exige_login(): void
    {
        // Regressao: o sistema e fechado e todo o resto vive sob `auth`.
        // Se alguem mover este grupo para dentro do middleware por engano,
        // o link publico morre sem ninguem perceber.
        $this->get(route('pre-cadastro.inicio'))->assertOk();
    }
}
