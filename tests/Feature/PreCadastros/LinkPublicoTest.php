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

    /** Identidade nao confirmada (sem vinculo) para um CPF arbitrario. */
    private function identificadoComCpf(string $cpf): void
    {
        $this->withSession([
            IdentidadePublica::CHAVE => [
                'cpf' => $cpf,
                'data_nascimento' => '1980-05-05',
                'membro_id' => null,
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
     * sobrescrevendo campos, apagando o vinculo com `Membro`, apagando
     * filhos, apagando a foto — a proposta pendente de quem esse CPF
     * pertence de verdade.
     *
     * A ficha (`membro_id`, um filho, uma foto) da vitima cobre os tres
     * outros estragos que o C1 original causava — so o `nome` seria
     * insuficiente, porque o payload do invasor manda o mesmo
     * `congregacao_id` da vitima de qualquer jeito (uma asserção nesse campo
     * passaria mesmo sem a correção).
     */
    public function test_identidade_nao_confirmada_nao_sobrescreve_proposta_pendente_de_outra_pessoa(): void
    {
        $membro = $this->membroConfirmado();

        $vitima = PreCadastro::factory()->create([
            'cpf' => self::CPF,
            'nome' => 'Vítima',
            'congregacao_id' => $this->sede->id,
            'membro_id' => $membro->id,
            'foto' => 'ibpaz/pre-cadastros/vitima.jpg',
        ]);
        $vitima->filhos()->create(['nome' => 'Filho da Vítima', 'data_nascimento' => '2015-01-01']);
        Storage::disk('local')->put($vitima->foto, 'conteudo-da-foto-da-vitima');

        // `identificado()` sem argumento grava membro_id e pre_cadastro_id
        // nulos na sessao — identidade nao confirmada, exatamente o que uma
        // data de nascimento errada produz em `identificar()`.
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), $this->ficha(['nome' => 'Invasor']))
            ->assertRedirect(route('pre-cadastro.recibo'));

        // A proposta da vitima continua intocada nos quatro pontos que o
        // sequestro original alcancava.
        $vitima->refresh();
        $this->assertSame('Vítima', $vitima->nome);
        $this->assertSame($membro->id, $vitima->membro_id);
        $this->assertSame(1, $vitima->filhos()->count());
        Storage::disk('local')->assertExists($vitima->foto);

        // A ficha do invasor nao sumiu em silencio: foi gravada em
        // quarentena, fora da fila normal, visivel para a secretaria decidir.
        $quarentena = PreCadastro::where('status', StatusPreCadastro::Quarentena)->first();
        $this->assertNotNull($quarentena);
        $this->assertSame('Invasor', $quarentena->nome);
        $this->assertNull($quarentena->membro_id);
        $this->assertSame(self::CPF, $quarentena->cpf);

        $this->assertSame(2, PreCadastro::count());
    }

    /**
     * O equivalente, no envio, do teste que sustenta `identificar()`
     * (`PreCadastroPublicoTest::test_data_errada_e_cpf_inexistente_sao_indistinguiveis`):
     * identidade nao confirmada colidindo com uma proposta pendente alheia e
     * identidade nao confirmada sobre um CPF completamente livre precisam
     * produzir a mesma resposta em todo canal observavel. Sem isto, dois
     * canais ficam abertos: **tempo** (a colisao pulando a gravacao inteira
     * seria mensuravel por quem testa CPFs) e **sequencia do protocolo** (a
     * colisao nao gravando nada faria o autoincrement nao avancar, revelando
     * "este CPF ja tem proposta" a quem submeter um CPF descartavel logo
     * depois e comparar os dois numeros).
     */
    public function test_colisao_nao_confirmada_e_cpf_livre_sao_indistinguiveis(): void
    {
        PreCadastro::factory()->create([
            'cpf' => self::CPF,
            'congregacao_id' => $this->sede->id,
        ]);

        $cpfLivre = '06361063909';

        $antesDaColisao = PreCadastro::count();
        $this->identificadoComCpf(self::CPF);
        $comColisao = $this->post(route('pre-cadastro.enviar'), $this->ficha());
        $sessaoComColisao = session()->all();
        $propsComColisao = $this->get(route('pre-cadastro.recibo'))->inertiaProps();

        $this->flushSession();

        $antesDoLivre = PreCadastro::count();
        $this->identificadoComCpf($cpfLivre);
        $semColisao = $this->post(route('pre-cadastro.enviar'), $this->ficha());
        $sessaoSemColisao = session()->all();
        $propsSemColisao = $this->get(route('pre-cadastro.recibo'))->inertiaProps();

        // O ponto que a comparacao de sessao/props abaixo **nao** capta: os
        // dois envios precisam gravar uma linha nova cada um. Um early-return
        // que devolve o recibo de `$existente` sem escrever produz a mesma
        // sessao e as mesmas props (o unico prop da tela e o protocolo, que
        // ja fica de fora da comparacao) — so a contagem de linhas denuncia
        // que a colisao descartou a ficha em vez de gravar. Ver a prova de
        // sensibilidade no relatorio: revertida para o early-return da rodada
        // anterior, so estas duas asserções (nao as de sessao/props) ficam
        // vermelhas.
        $this->assertSame(1, PreCadastro::count() - $antesDoLivre, 'O CPF livre precisa gravar uma linha nova.');
        $this->assertSame(
            1,
            $antesDoLivre - $antesDaColisao,
            'A colisao nao confirmada precisa gravar uma linha nova (quarentena), nao descartar a ficha.',
        );

        $this->assertSame($comColisao->getStatusCode(), $semColisao->getStatusCode());
        $this->assertSame(
            $comColisao->headers->get('Location'),
            $semColisao->headers->get('Location'),
        );

        // `_token` e ruido do `flushSession()` entre os dois envios (gira o
        // CSRF por seguranca, sem relacao com o comportamento sob teste). O
        // protocolo e o unico dado que os dois casos tem, de proposito,
        // diferente — cada envio grava a propria linha, com o proprio id.
        // `session()->put('pre_cadastro.protocolo', ...)` usa `Arr::set()`
        // por baixo, entao a chave fica aninhada (`['pre_cadastro']['protocolo']`),
        // nao numa chave plana com ponto no nome. Tirando os dois, sessao e
        // props precisam ser identicas byte a byte.
        unset($sessaoComColisao['_token'], $sessaoSemColisao['_token']);
        unset($sessaoComColisao['pre_cadastro']['protocolo'], $sessaoSemColisao['pre_cadastro']['protocolo']);
        $this->assertSame($sessaoComColisao, $sessaoSemColisao);

        unset($propsComColisao['protocolo'], $propsSemColisao['protocolo']);
        $this->assertSame($propsComColisao, $propsSemColisao);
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
     * I1 da revisao de seguranca: mover a exclusao da foto antiga para
     * `DB::afterCommit()` protege contra reverter com o arquivo ja apagado
     * do disco — mas nada garantia que o arquivo *de fato* sumisse depois de
     * um reenvio bem-sucedido de verdade. Sem este teste, um `afterCommit`
     * que nunca disparasse (callback esquecido, condicao invertida) deixaria
     * a suite inteira verde enquanto arquivos orfaos se acumulassem no disco
     * privado.
     */
    public function test_reenvio_com_foto_nova_apaga_a_foto_antiga_do_disco(): void
    {
        $membro = $this->membroConfirmado();
        $this->identificado($membro->id);

        $imagem1 = imagecreatetruecolor(60, 60);
        $origem1 = tempnam(sys_get_temp_dir(), 'foto1').'.jpg';
        imagejpeg($imagem1, $origem1);
        imagedestroy($imagem1);

        $this->post(route('pre-cadastro.enviar'), $this->ficha([
            'foto' => new UploadedFile($origem1, 'primeira.jpg', 'image/jpeg', test: true),
        ]))->assertRedirect(route('pre-cadastro.recibo'));

        $fotoAntiga = PreCadastro::first()?->foto;
        $this->assertNotNull($fotoAntiga);
        Storage::disk('local')->assertExists($fotoAntiga);

        $this->identificado($membro->id);

        $imagem2 = imagecreatetruecolor(60, 60);
        $origem2 = tempnam(sys_get_temp_dir(), 'foto2').'.jpg';
        imagejpeg($imagem2, $origem2);
        imagedestroy($imagem2);

        $this->post(route('pre-cadastro.enviar'), $this->ficha([
            'foto' => new UploadedFile($origem2, 'segunda.jpg', 'image/jpeg', test: true),
        ]))->assertRedirect(route('pre-cadastro.recibo'));

        $fotoNova = PreCadastro::first()?->foto;
        $this->assertNotNull($fotoNova);
        $this->assertNotSame($fotoAntiga, $fotoNova);

        Storage::disk('local')->assertExists($fotoNova);
        Storage::disk('local')->assertMissing($fotoAntiga);
    }

    /**
     * I2 da revisao de seguranca: o ramo `guardar() === null` nunca era
     * exercitado — "upload que falha nao apaga a foto existente" era
     * verdade so por acidente de leitura de codigo, sem teste nenhum
     * defendendo isso do proximo edit.
     *
     * As asserções de redirect/sem-erro em cada `post()` sao a diferença
     * entre este teste provar alguma coisa e passar sem nunca entrar no
     * ramo que ele existe para fixar: se `jpegComDimensoesEnormes()` algum
     * dia fosse recusado pelas regras `image`/`mimes` do FormRequest (em vez
     * de passar na validação e so ser recusado depois, dentro de
     * `guardar()`), o segundo envio falharia a validação e nunca chegaria
     * perto do branch — e sem pinar o sucesso aqui, o teste continuaria
     * verde por acidente.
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
        ]))->assertRedirect(route('pre-cadastro.recibo'));

        $fotoOriginal = PreCadastro::first()?->foto;
        $this->assertNotNull($fotoOriginal);

        $this->identificado($membro->id);

        $this->post(route('pre-cadastro.enviar'), $this->ficha([
            'foto' => $this->jpegComDimensoesEnormes(),
        ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('pre-cadastro.recibo'));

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
     * A identidade desta requisicao e **nao confirmada** (mesmo CPF, sem
     * vinculo — `identificado()` sem argumento). R14-5 da revisao de
     * seguranca corrigiu o raciocinio anterior deste teste ("quem perde a
     * corrida nao precisa de linha propria, e a mesma pessoa em duas abas"):
     * isso so vale para identidade **confirmada** (coberto no teste
     * seguinte). Para identidade nao confirmada, descartar a ficha da
     * corrida reabriria o mesmo oraculo que a quarentena sequencial existe
     * para fechar — a diferenca e so a porta de entrada (corrida em vez de
     * sequencial). Por isso quem perde aqui grava a propria quarentena, e a
     * suite fica com duas linhas: a concorrente (pendente) e a quarentena
     * (desta requisicao).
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

        // A concorrente (pendente) sobrevive intocada, e quem perdeu a
        // corrida ganhou a propria quarentena — nao foi descartado.
        $this->assertSame(2, PreCadastro::count());
        $this->assertNotNull(PreCadastro::pendentes()->firstWhere('cpf', self::CPF));
        $this->assertNotNull(
            PreCadastro::where('status', StatusPreCadastro::Quarentena)->where('cpf', self::CPF)->first(),
        );
    }

    /**
     * Item menor da revisao de seguranca: quando a identidade e confirmada
     * (o CPF e comprovadamente da mesma pessoa que esta enviando), perder a
     * corrida de M4 nao pode descartar a ficha que ela preencheu so porque a
     * outra aba venceu — reaplica os dados dela sobre a proposta vencedora,
     * em vez de so mostrar o recibo com o conteudo de quem chegou primeiro.
     */
    public function test_disputa_de_envio_simultaneo_com_identidade_confirmada_reaplica_os_dados(): void
    {
        $membro = $this->membroConfirmado();
        $this->identificado($membro->id);

        $jaCriouConcorrente = false;

        DB::listen(function (QueryExecuted $evento) use (&$jaCriouConcorrente): void {
            if ($jaCriouConcorrente || ! in_array(self::CPF, $evento->bindings, true)) {
                return;
            }

            $jaCriouConcorrente = true;

            // A "outra aba" que ganhou a corrida — nome deliberadamente
            // diferente do que esta submissao vai mandar, para o teste
            // conseguir distinguir "so mostrou o recibo de quem ganhou" de
            // "reaplicou os meus dados por cima".
            PreCadastro::factory()->create([
                'cpf' => self::CPF,
                'nome' => 'Nome Da Outra Aba',
                'congregacao_id' => $this->sede->id,
            ]);
        });

        $this->post(route('pre-cadastro.enviar'), $this->ficha(['nome' => 'Nome Desta Submissao']))
            ->assertRedirect(route('pre-cadastro.recibo'));

        $this->assertSame(1, PreCadastro::count());
        $this->assertSame('Nome Desta Submissao', PreCadastro::first()?->nome);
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
