<?php

namespace Tests\Feature\PreCadastros;

use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Support\IdentidadePublica;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LinkPublicoTest extends TestCase
{
    use RefreshDatabase;

    private const CPF = '00474330192';

    private Congregacao $sede;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->sede = Congregacao::factory()->sede()->create();
    }

    private function identificado(?int $membroId = null): void
    {
        $this->withSession([
            IdentidadePublica::CHAVE => [
                'cpf' => self::CPF,
                'data_nascimento' => '1991-01-01',
                'membro_id' => $membroId,
                'pre_cadastro_id' => null,
                'expira_em' => now()->addMinutes(30)->getTimestamp(),
            ],
        ]);
    }

    /**
     * Um `Membro` real com o CPF de teste, para os cenarios que precisam de
     * identidade **confirmada** — reenviar so reaproveita a propria proposta
     * pendente quando `IdentidadePublica::conferida()` bate (ver C1 do
     * relatorio de seguranca: identidade nao confirmada nunca pode
     * reaproveitar proposta de ninguem).
     */
    private function membroConfirmado(): Membro
    {
        return Membro::factory()->for($this->sede)->create([
            'cpf' => self::CPF,
            'data_nascimento' => '1991-01-01',
        ]);
    }

    /**
     * @param  array<string, mixed>  $extras
     * @return array<string, mixed>
     */
    private function ficha(array $extras = []): array
    {
        return [
            'nome' => 'Laíze Santos',
            'congregacao_id' => $this->sede->id,
            'data_nascimento' => '1991-01-01',
            'consentimento' => true,
            ...$extras,
        ];
    }

    /**
     * JPEG minimo — so os marcadores que `getimagesize()` precisa pra ler
     * largura/altura do cabecalho SOF0, sem dado de pixel nenhum atras. Passa
     * na validacao `image` do FormRequest (e um JPEG valido o bastante para
     * isso), mas `FotoDePreCadastro::guardar()` recusa por causa do teto de
     * pixels — devolve `null` sem gravar nada. Mesma tecnica de
     * `FotoTest::jpegComDimensoesEnormes()` (Task 13).
     */
    private function jpegComDimensoesEnormes(): UploadedFile
    {
        $largura = 65500;
        $altura = 65500;

        $corpo = "\x08".pack('n', $altura).pack('n', $largura)
            ."\x03\x01\x22\x00\x02\x11\x01\x03\x11\x01";
        $sof0 = "\xFF\xC0".pack('n', 2 + strlen($corpo)).$corpo;

        $caminho = tempnam(sys_get_temp_dir(), 'gigante').'.jpg';
        file_put_contents($caminho, "\xFF\xD8".$sof0."\xFF\xD9");

        return new UploadedFile($caminho, 'gigante.jpg', 'image/jpeg', test: true);
    }

    public function test_envio_cria_proposta_pendente(): void
    {
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), $this->ficha([
            'celular' => '(65) 99629-9503',
            'cidade' => 'Cuiabá',
            'estado' => 'mt',
        ]))->assertRedirect(route('pre-cadastro.recibo'));

        $proposta = PreCadastro::firstWhere('cpf', self::CPF);

        $this->assertNotNull($proposta);
        $this->assertSame(StatusPreCadastro::Pendente, $proposta->status);
        $this->assertSame(OrigemPreCadastro::LinkPublico, $proposta->origem);
        $this->assertSame('65996299503', $proposta->celular);
        $this->assertSame('MT', $proposta->estado);
        $this->assertNotNull($proposta->consentimento_em);
        $this->assertNotNull($proposta->consentimento_ip);
    }

    public function test_o_cpf_gravado_vem_da_sessao_e_nao_do_formulario(): void
    {
        // Sem isto, quem se identifica com o proprio CPF poderia cadastrar
        // ficha em nome de outra pessoa trocando o campo no envio.
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), $this->ficha(['cpf' => '06361063909']));

        $this->assertSame(1, PreCadastro::count());
        $this->assertSame(self::CPF, PreCadastro::first()?->cpf);
    }

    public function test_membro_identificado_gera_proposta_de_atualizacao(): void
    {
        $membro = $this->membroConfirmado();
        $this->identificado($membro->id);

        $this->post(route('pre-cadastro.enviar'), $this->ficha());

        $proposta = PreCadastro::firstWhere('cpf', self::CPF);

        $this->assertSame($membro->id, $proposta?->membro_id);

        // A ficha viva nao e tocada antes da aprovacao. `assertNotNull`
        // primeiro: com `?->`, `assertNotSame` passaria mudo se `fresh()`
        // devolvesse null (ex.: o membro tivesse sido apagado) — o oposto
        // do que este teste protege.
        $membroAtualizado = $membro->fresh();
        $this->assertNotNull($membroAtualizado);
        $this->assertNotSame('Laíze Santos', $membroAtualizado->nome);
    }

    public function test_reenvio_substitui_a_propria_proposta_pendente(): void
    {
        // Identidade **confirmada** (membro real, CPF + data de nascimento
        // batendo): reenvio com identidade nao confirmada colidindo com
        // proposta de outra pessoa e o cenario do teste seguinte, e tem que
        // dar um resultado bem diferente deste aqui.
        $membro = $this->membroConfirmado();

        $this->identificado($membro->id);
        $this->post(route('pre-cadastro.enviar'), $this->ficha(['nome' => 'Primeira Versão']));

        $this->identificado($membro->id);
        $this->post(route('pre-cadastro.enviar'), $this->ficha(['nome' => 'Segunda Versão']));

        $this->assertSame(1, PreCadastro::count());
        $this->assertSame('Segunda Versão', PreCadastro::first()?->nome);
    }

    /**
     * C1 da revisao de seguranca: `identificar()` (Task 12) grava sessao
     * valida pra **qualquer** CPF digitado, de proposito — e o que faz "CPF
     * errado" e "CPF inexistente" darem a mesma resposta. Sem a checagem de
     * `conferida()` em `enviar()`, esse mesmo desenho permitia que quem
     * soubesse o CPF de outra pessoa (informacao rotineiramente disponivel
     * no Brasil) identificasse com qualquer data de nascimento e assumisse —
     * sobrescrevendo campos, apagando filhos, apagando a foto — a proposta
     * pendente de quem esse CPF pertence de verdade.
     */
    public function test_identidade_nao_confirmada_nao_sobrescreve_proposta_pendente_de_outra_pessoa(): void
    {
        $vitima = PreCadastro::factory()->create([
            'cpf' => self::CPF,
            'nome' => 'Vítima',
            'congregacao_id' => $this->sede->id,
        ]);

        // `identificado()` sem argumento grava membro_id e pre_cadastro_id
        // nulos na sessao — identidade nao confirmada, exatamente o que uma
        // data de nascimento errada produz em `identificar()`.
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), $this->ficha(['nome' => 'Invasor']))
            ->assertRedirect(route('pre-cadastro.recibo'));

        $this->assertSame(1, PreCadastro::count());
        $vitima->refresh();
        $this->assertSame('Vítima', $vitima->nome);
        $this->assertSame($this->sede->id, $vitima->congregacao_id);
    }

    public function test_consentimento_e_obrigatorio(): void
    {
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), $this->ficha(['consentimento' => false]))
            ->assertSessionHasErrors(['consentimento']);

        $this->assertSame(0, PreCadastro::count());
    }

    public function test_nome_e_congregacao_sao_obrigatorios(): void
    {
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), [
            'consentimento' => true,
            'data_nascimento' => '1991-01-01',
        ])->assertSessionHasErrors(['nome', 'congregacao_id']);
    }

    public function test_sexo_nao_e_obrigatorio(): void
    {
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), $this->ficha())
            ->assertSessionHasNoErrors();
    }

    public function test_envio_sem_identificacao_volta_para_o_inicio(): void
    {
        $this->post(route('pre-cadastro.enviar'), $this->ficha())
            ->assertRedirect(route('pre-cadastro.inicio'));

        $this->assertSame(0, PreCadastro::count());
    }

    public function test_a_identificacao_e_encerrada_apos_o_envio(): void
    {
        // A ficha nao continua editavel num computador compartilhado.
        $this->identificado();
        $this->post(route('pre-cadastro.enviar'), $this->ficha());

        $this->get(route('pre-cadastro.ficha'))->assertRedirect(route('pre-cadastro.inicio'));
    }

    public function test_recibo_mostra_o_protocolo(): void
    {
        $this->identificado();
        $this->post(route('pre-cadastro.enviar'), $this->ficha());

        $this->get(route('pre-cadastro.recibo'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->component('Publico/PreCadastro/Recibo')
                ->has('protocolo')
            );
    }

    public function test_recibo_sem_envio_volta_para_o_inicio(): void
    {
        $this->get(route('pre-cadastro.recibo'))->assertRedirect(route('pre-cadastro.inicio'));
    }

    public function test_filhos_sao_gravados(): void
    {
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), $this->ficha([
            'filhos' => [
                ['nome' => 'Joana', 'data_nascimento' => '2015-03-02'],
                ['nome' => 'Pedro', 'data_nascimento' => null],
            ],
        ]));

        $this->assertSame(2, PreCadastro::first()?->filhos()->count());
    }

    /**
     * I2 da revisao de seguranca: apagar o `filhos()->delete()` de
     * `enviar()` faz os 14 testes originais continuarem verdes — nenhum deles
     * reenvia com uma lista **menor** do que a anterior. Este teste so passa
     * com a substituicao de verdade.
     */
    public function test_reenvio_com_menos_filhos_substitui_a_lista_anterior(): void
    {
        $membro = $this->membroConfirmado();

        $this->identificado($membro->id);
        $this->post(route('pre-cadastro.enviar'), $this->ficha([
            'filhos' => [
                ['nome' => 'Joana', 'data_nascimento' => '2015-03-02'],
                ['nome' => 'Pedro', 'data_nascimento' => null],
                ['nome' => 'Ana', 'data_nascimento' => '2018-01-01'],
            ],
        ]));

        $this->identificado($membro->id);
        $this->post(route('pre-cadastro.enviar'), $this->ficha([
            'filhos' => [
                ['nome' => 'Joana', 'data_nascimento' => '2015-03-02'],
            ],
        ]));

        $proposta = PreCadastro::first();

        $this->assertSame(1, $proposta?->filhos()->count());
        $this->assertSame('Joana', $proposta?->filhos()->first()?->nome);
    }

    public function test_a_foto_e_gravada_no_disco_privado(): void
    {
        $this->identificado();

        $imagem = imagecreatetruecolor(60, 60);
        $origem = tempnam(sys_get_temp_dir(), 'foto').'.jpg';
        imagejpeg($imagem, $origem);
        imagedestroy($imagem);

        $this->post(route('pre-cadastro.enviar'), $this->ficha([
            'foto' => new UploadedFile($origem, 'minha.jpg', 'image/jpeg', test: true),
        ]));

        $proposta = PreCadastro::first();

        $this->assertNotNull($proposta?->foto);
        $this->assertStringStartsWith('ibpaz/pre-cadastros/', $proposta->foto);
        Storage::disk('local')->assertExists($proposta->foto);
    }

    /**
     * I2 da revisao de seguranca: o ramo `guardar() === null` nunca era
     * exercitado — "upload que falha nao apaga a foto existente" era
     * verdade so por acidente de leitura de codigo, sem teste nenhum
     * defendendo isso do proximo edit.
     */
    public function test_falha_no_upload_nao_apaga_a_foto_existente(): void
    {
        $membro = $this->membroConfirmado();
        $this->identificado($membro->id);

        $imagem = imagecreatetruecolor(60, 60);
        $origem = tempnam(sys_get_temp_dir(), 'foto').'.jpg';
        imagejpeg($imagem, $origem);
        imagedestroy($imagem);

        $this->post(route('pre-cadastro.enviar'), $this->ficha([
            'foto' => new UploadedFile($origem, 'minha.jpg', 'image/jpeg', test: true),
        ]));

        $fotoOriginal = PreCadastro::first()?->foto;
        $this->assertNotNull($fotoOriginal);

        $this->identificado($membro->id);

        $this->post(route('pre-cadastro.enviar'), $this->ficha([
            'foto' => $this->jpegComDimensoesEnormes(),
        ]));

        $proposta = PreCadastro::first();

        $this->assertSame($fotoOriginal, $proposta?->foto);
        Storage::disk('local')->assertExists($fotoOriginal);
    }

    /**
     * M4 da revisao de seguranca: duas abas ou um duplo clique fazem duas
     * requisicoes lerem "sem proposta pendente" antes de qualquer uma
     * escrever. O listener abaixo simula exatamente essa janela numa unica
     * conexao: dispara na primeira query cujos bindings incluem o CPF de
     * teste — que e a propria consulta de "existe proposta pendente?" de
     * `enviar()` — e grava por baixo uma proposta concorrente pendente para o
     * mesmo CPF, imediatamente antes do INSERT da proposta que o `enviar()`
     * sob teste esta prestes a fazer. O INSERT dele esbarra no unique de
     * `cpf_pendente` contra essa concorrente — igual bateria contra a
     * proposta que a outra aba tivesse de fato commitado primeiro.
     *
     * A propria transacao do `enviar()` sob teste reverte inteira quando o
     * INSERT falha (e essa reversao nao leva a concorrente junto, porque ela
     * foi gravada **fora** dessa transacao) — entao so sobra uma linha no
     * banco, a da concorrente. Isso e o comportamento certo, nao um defeito
     * do teste: quem perde a corrida nao precisa de uma segunda linha
     * propria, porque o cenario real e a mesma pessoa em duas abas — o
     * recibo da que "ganhou" ja e o recibo dela.
     *
     * O listener e local ao teste (a aplicacao inteira, dispatcher de
     * eventos incluso, e recriada do zero a cada metodo de teste pelo
     * bootstrap do Laravel) — nao precisa de limpeza manual.
     */
    public function test_disputa_de_envio_simultaneo_nao_derruba_o_formulario(): void
    {
        $this->identificado();

        $jaCriouConcorrente = false;

        DB::listen(function (QueryExecuted $evento) use (&$jaCriouConcorrente): void {
            if ($jaCriouConcorrente || ! in_array(self::CPF, $evento->bindings, true)) {
                return;
            }

            $jaCriouConcorrente = true;

            PreCadastro::factory()->create([
                'cpf' => self::CPF,
                'congregacao_id' => $this->sede->id,
            ]);
        });

        // O ponto central: nao pode dar 500. Sem a captura da QueryException,
        // esta chamada lancaria e a asserção de redirect abaixo falharia.
        $this->post(route('pre-cadastro.enviar'), $this->ficha())
            ->assertRedirect(route('pre-cadastro.recibo'));

        $this->assertSame(1, PreCadastro::count());
        $this->assertNotNull(PreCadastro::pendentes()->firstWhere('cpf', self::CPF));
    }

    public function test_rate_limit_do_envio(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->identificado();
            $this->post(route('pre-cadastro.enviar'), $this->ficha())->assertRedirect();
        }

        $this->identificado();
        $this->post(route('pre-cadastro.enviar'), $this->ficha())->assertStatus(429);
    }
}
