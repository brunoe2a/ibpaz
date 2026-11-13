<?php

namespace Tests\Feature\Site;

use App\Services\ImagemDoSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImagemDoSiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
    }

    private function caminho(string $uuid): string
    {
        return trim((string) config('ibpaz.storage.prefixo'), '/')."/site/{$uuid}.jpg";
    }

    public function test_guarda_como_jpeg_com_nome_uuid(): void
    {
        $uuid = app(ImagemDoSite::class)->guardar(UploadedFile::fake()->image('x.png', 3000, 2000));

        $this->assertNotNull($uuid);
        $this->assertTrue(Str::isUuid($uuid));
        Storage::assertExists($this->caminho($uuid));
        $tamanho = getimagesizefromstring(Storage::get($this->caminho($uuid)));
        $this->assertSame(1920, $tamanho[0]);
        $this->assertSame('image/jpeg', $tamanho['mime']);
    }

    public function test_recusa_arquivo_que_nao_e_imagem(): void
    {
        $uuid = app(ImagemDoSite::class)->guardar(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'));

        $this->assertNull($uuid);
    }

    public function test_substituir_apaga_a_anterior_e_sem_arquivo_novo_devolve_a_anterior(): void
    {
        $servico = app(ImagemDoSite::class);
        $antiga = $servico->guardar(UploadedFile::fake()->image('a.jpg', 400, 300));

        $this->assertSame($antiga, $servico->substituir(null, $antiga));
        Storage::assertExists($this->caminho($antiga));

        $nova = $servico->substituir(UploadedFile::fake()->image('b.jpg', 400, 300), $antiga);

        $this->assertNotSame($antiga, $nova);
        Storage::assertMissing($this->caminho($antiga));
        Storage::assertExists($this->caminho($nova));
    }

    public function test_substituir_com_arquivo_invalido_preserva_a_anterior(): void
    {
        $servico = app(ImagemDoSite::class);
        $antiga = $servico->guardar(UploadedFile::fake()->image('a.jpg', 400, 300));

        $resultado = $servico->substituir(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), $antiga);

        $this->assertSame($antiga, $resultado);
        Storage::assertExists($this->caminho($antiga));
    }

    public function test_apagar_remove_o_arquivo_e_ignora_nulo(): void
    {
        $servico = app(ImagemDoSite::class);
        $uuid = $servico->guardar(UploadedFile::fake()->image('a.jpg', 400, 300));

        $servico->apagar(null);
        $servico->apagar($uuid);

        Storage::assertMissing($this->caminho($uuid));
    }

    public function test_url_e_absoluta_ou_nula(): void
    {
        $servico = app(ImagemDoSite::class);
        $uuid = (string) Str::uuid();

        $this->assertSame(route('api.site.imagem', $uuid), $servico->url($uuid));
        $this->assertStringStartsWith('http', (string) $servico->url($uuid));
        $this->assertNull($servico->url(null));
        $this->assertNull($servico->url(''));
    }

    public function test_serve_imagem_com_cache_imutavel(): void
    {
        $uuid = app(ImagemDoSite::class)->guardar(UploadedFile::fake()->image('x.jpg', 400, 300));

        // Sem header Authorization: <img src> nao manda token.
        $resposta = $this->get(route('api.site.imagem', $uuid));

        $resposta->assertOk();
        $this->assertSame('image/jpeg', $resposta->headers->get('Content-Type'));
        $this->assertStringContainsString('immutable', $resposta->headers->get('Cache-Control'));
        $this->assertStringContainsString('public', $resposta->headers->get('Cache-Control'));
    }

    public function test_imagem_inexistente_ou_nome_invalido_da_404(): void
    {
        $this->get(route('api.site.imagem', (string) Str::uuid()))->assertNotFound();
        $this->get('/api/site/v1/imagens/..%2F..%2F.env')->assertNotFound();
        $this->get('/api/site/v1/imagens/nao-e-uuid')->assertNotFound();
    }
}
