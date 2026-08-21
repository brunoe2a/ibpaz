<?php

namespace Tests\Feature\PreCadastros;

use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Support\IdentidadePublica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        $membro = Membro::factory()->for($this->sede)->create([
            'cpf' => self::CPF,
            'data_nascimento' => '1991-01-01',
        ]);
        $this->identificado($membro->id);

        $this->post(route('pre-cadastro.enviar'), $this->ficha());

        $proposta = PreCadastro::firstWhere('cpf', self::CPF);

        $this->assertSame($membro->id, $proposta?->membro_id);
        // A ficha viva nao e tocada antes da aprovacao.
        $this->assertNotSame('Laíze Santos', $membro->fresh()?->nome);
    }

    public function test_reenvio_substitui_a_propria_proposta_pendente(): void
    {
        $this->identificado();
        $this->post(route('pre-cadastro.enviar'), $this->ficha(['nome' => 'Primeira Versão']));

        $this->identificado();
        $this->post(route('pre-cadastro.enviar'), $this->ficha(['nome' => 'Segunda Versão']));

        $this->assertSame(1, PreCadastro::count());
        $this->assertSame('Segunda Versão', PreCadastro::first()?->nome);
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
