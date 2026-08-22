<?php

namespace Tests\Feature\PreCadastros;

use App\Models\Congregacao;
use App\Models\PreCadastro;
use App\Services\FotoDePreCadastro;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class FotoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function servico(): FotoDePreCadastro
    {
        return app(FotoDePreCadastro::class);
    }

    /** JPEG de verdade, com um comentario EXIF plantado. */
    private function jpegComExif(): UploadedFile
    {
        $imagem = imagecreatetruecolor(120, 120);
        $caminho = tempnam(sys_get_temp_dir(), 'foto').'.jpg';
        imagejpeg($imagem, $caminho);
        imagedestroy($imagem);

        // Marcador facil de procurar no arquivo depois.
        file_put_contents($caminho, file_get_contents($caminho)."\x00PAYLOAD-PLANTADO");

        return new UploadedFile($caminho, 'foto.jpg', 'image/jpeg', test: true);
    }

    /**
     * JPEG minimo — so os marcadores que `getimagesize()` precisa para ler
     * largura/altura do cabecalho SOF0, sem dado de pixel nenhum atras.
     * Suficiente para provar o teto de pixels: `getimagesize()` nao
     * decodifica a imagem para ler as dimensoes, e nem `guardar()` deveria
     * chegar a tentar.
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

    public function test_aceita_jpeg_de_verdade(): void
    {
        $caminho = $this->servico()->guardar($this->jpegComExif());

        $this->assertNotNull($caminho);
        Storage::disk('local')->assertExists($caminho);
        $this->assertStringEndsWith('.jpg', $caminho);

        // `jpegComExif()` tem 120x120 — abaixo do LADO_MAXIMO, entao este e
        // o unico teste que decodifica de verdade a saida do ramo "sem
        // redimensionar" de reduzir(). Sem isto, um arquivo truncado ou
        // corrompido por um aliasing entre $imagem e $reduzida passaria
        // batido: os dois asserts acima so confirmam existencia e sufixo do
        // nome, nunca que os bytes gravados sao uma imagem valida.
        $temporario = tempnam(sys_get_temp_dir(), 'saida');
        file_put_contents($temporario, Storage::disk('local')->get($caminho));

        $this->assertNotFalse(getimagesize($temporario));
    }

    public function test_recusa_dimensoes_gigantescas(): void
    {
        // Bomba de descompressao: poucos bytes no arquivo, mas o cabecalho
        // declara 65500x65500 (~4,3 bilhoes de pixels) — decodificar isso
        // estouraria o memory_limit do PHP-FPM bem antes de reduzir() ter
        // chance de agir. guardar() precisa recusar so de olhar as
        // dimensoes do getimagesize(), sem chegar a chamar
        // imagecreatefromstring().
        $this->assertNull($this->servico()->guardar($this->jpegComDimensoesEnormes()));
    }

    public function test_o_conteudo_plantado_nao_sobrevive_ao_reencode(): void
    {
        // O coracao da protecao: o arquivo gravado e um JPEG novo, feito pelo
        // servidor a partir dos pixels — nao o arquivo que chegou.
        $caminho = $this->servico()->guardar($this->jpegComExif());

        $this->assertNotNull($caminho);
        $conteudo = Storage::disk('local')->get($caminho);

        $this->assertStringNotContainsString('PAYLOAD-PLANTADO', (string) $conteudo);
    }

    public function test_recusa_php_disfarcado_de_jpeg(): void
    {
        $caminho = tempnam(sys_get_temp_dir(), 'falso').'.jpg';
        file_put_contents($caminho, "<?php system(\$_GET['c']); ?>");

        $arquivo = new UploadedFile($caminho, 'inocente.jpg', 'image/jpeg', test: true);

        $this->assertNull($this->servico()->guardar($arquivo));
    }

    public function test_recusa_svg(): void
    {
        // SVG e XML: carrega <script> e serve de vetor de XSS se for servido
        // como imagem. GD nao decodifica SVG, entao ele morre no re-encode —
        // este teste garante que a porta continua fechada.
        $caminho = tempnam(sys_get_temp_dir(), 'svg').'.svg';
        file_put_contents($caminho, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $arquivo = new UploadedFile($caminho, 'foto.svg', 'image/svg+xml', test: true);

        $this->assertNull($this->servico()->guardar($arquivo));
    }

    public function test_o_nome_enviado_nunca_vai_para_o_disco(): void
    {
        $imagem = imagecreatetruecolor(50, 50);
        $origem = tempnam(sys_get_temp_dir(), 'foto').'.jpg';
        imagejpeg($imagem, $origem);
        imagedestroy($imagem);

        $arquivo = new UploadedFile($origem, '../../etc/passwd.jpg', 'image/jpeg', test: true);
        $caminho = $this->servico()->guardar($arquivo);

        $this->assertNotNull($caminho);
        $this->assertStringNotContainsString('passwd', $caminho);
        $this->assertStringNotContainsString('..', $caminho);
    }

    public function test_a_imagem_e_reduzida(): void
    {
        $imagem = imagecreatetruecolor(2400, 1800);
        $origem = tempnam(sys_get_temp_dir(), 'grande').'.jpg';
        imagejpeg($imagem, $origem);
        imagedestroy($imagem);

        $caminho = $this->servico()->guardar(new UploadedFile($origem, 'g.jpg', 'image/jpeg', test: true));

        $this->assertNotNull($caminho);
        $temporario = tempnam(sys_get_temp_dir(), 'saida');
        file_put_contents($temporario, Storage::disk('local')->get($caminho));
        [$largura, $altura] = getimagesize($temporario);

        $this->assertLessThanOrEqual(800, $largura);
        $this->assertLessThanOrEqual(800, $altura);
    }

    public function test_a_foto_nao_abre_sem_autenticacao(): void
    {
        $proposta = PreCadastro::factory()->create(['foto' => 'ibpaz/pre-cadastros/x.jpg']);

        $this->get(route('pre-cadastros.foto', $proposta))->assertRedirect(route('login'));
    }

    public function test_lider_de_departamento_nao_ve_a_foto(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);
        $proposta = PreCadastro::factory()->create(['foto' => 'ibpaz/pre-cadastros/x.jpg']);

        $this->actingAs($lider)->get(route('pre-cadastros.foto', $proposta))->assertForbidden();
    }

    /**
     * `test_lider_de_departamento_nao_ve_a_foto` acima nao prova
     * `garantirAcesso()`: o papel de lider nao tem `pre-cadastros.visualizar`
     * nenhuma, entao o 403 sai do middleware da rota, antes do controller. O
     * Proof 3 do relatorio da Task 13 mostrou isso na pratica — tirar o
     * middleware daquele teste vira 404, nao 500/403, porque
     * `garantirAcesso()` deixa passar. Isolamento de tenant no `CLAUDE.md` da
     * raiz pede teste proprio para toda leitura de dado nova: uma secretaria
     * (que TEM a permissao) presa a uma congregacao tentando ver a foto de
     * uma proposta de outra e o caso que de fato exercita a checagem.
     */
    public function test_secretaria_presa_a_uma_congregacao_nao_ve_a_foto_de_outra(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();
        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $sede->id],
        );

        $propostaDeFora = PreCadastro::factory()
            ->for($filial, 'congregacao')
            ->create(['foto' => 'ibpaz/pre-cadastros/x.jpg']);

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.foto', $propostaDeFora))
            ->assertForbidden();
    }

    public function test_secretaria_baixa_a_foto_como_anexo(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $imagem = imagecreatetruecolor(50, 50);
        $origem = tempnam(sys_get_temp_dir(), 'foto').'.jpg';
        imagejpeg($imagem, $origem);
        imagedestroy($imagem);

        $caminho = $this->servico()->guardar(new UploadedFile($origem, 'f.jpg', 'image/jpeg', test: true));
        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create(['foto' => $caminho]);

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.foto', $proposta))
            ->assertOk()
            ->assertHeader('content-type', 'image/jpeg')
            // Anexo, nunca inline: mesmo com re-encode, o navegador nao
            // interpreta o que vem de fora dentro da origem do sistema.
            ->assertHeader('content-disposition', 'attachment; filename=foto.jpg');
    }

    public function test_proposta_sem_foto_devolve_404(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $proposta = PreCadastro::factory()->create(['foto' => null]);

        $this->actingAs($secretaria)->get(route('pre-cadastros.foto', $proposta))->assertNotFound();
    }
}
