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

    public function test_aceita_jpeg_de_verdade(): void
    {
        $caminho = $this->servico()->guardar($this->jpegComExif());

        $this->assertNotNull($caminho);
        Storage::disk('local')->assertExists($caminho);
        $this->assertStringEndsWith('.jpg', $caminho);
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
