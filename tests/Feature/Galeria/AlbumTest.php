<?php

namespace Tests\Feature\Galeria;

use App\Models\Album;
use App\Models\AlbumFoto;
use App\Models\Congregacao;
use App\Models\Evento;
use App\Models\User;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class AlbumTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    private Congregacao $filial;

    private User $secretaria;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));

        $this->sede = Congregacao::factory()->sede()->create();
        $this->filial = Congregacao::factory()->create();
        $this->secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function album(array $atributos = []): Album
    {
        return Album::query()->create([
            'congregacao_id' => $this->sede->id,
            'titulo' => 'Culto de Natal',
            ...$atributos,
        ]);
    }

    private function foto(Album $album): AlbumFoto
    {
        return AlbumFoto::query()->create([
            'album_id' => $album->id,
            'caminho' => "ibpaz/galeria/{$album->id}/a.jpg",
            'caminho_miniatura' => "ibpaz/galeria/{$album->id}/a-miniatura.jpg",
            'largura' => 100,
            'altura' => 100,
            'bytes' => 10,
        ]);
    }

    public function test_album_nasce_privado_e_com_slug_proprio(): void
    {
        $this->actingAs($this->secretaria)->post(route('albuns.store'), [
            'congregacao_id' => $this->sede->id,
            'titulo' => 'Culto de Natal',
            'publico' => false,
        ])->assertRedirect();

        $album = Album::query()->sole();

        $this->assertFalse($album->publico);
        $this->assertStringStartsWith('culto-de-natal-', $album->slug);
    }

    public function test_usuario_preso_a_uma_congregacao_nao_cria_album_em_outra(): void
    {
        $this->actingAs($this->secretaria)->post(route('albuns.store'), [
            'congregacao_id' => $this->filial->id,
            'titulo' => 'Invasão',
            'publico' => false,
        ])->assertSessionHasErrors('congregacao_id');

        $this->assertDatabaseCount('albuns', 0);
    }

    public function test_usuario_nao_abre_album_de_outra_congregacao(): void
    {
        $alheio = $this->album(['congregacao_id' => $this->filial->id]);
        $foto = $this->foto($alheio);

        $this->actingAs($this->secretaria)->get(route('albuns.show', $alheio))->assertForbidden();
        $this->actingAs($this->secretaria)
            ->get(route('albuns.fotos.arquivo', [$alheio, $foto, 'grande']))
            ->assertForbidden();
        $this->actingAs($this->secretaria)
            ->postJson(route('albuns.fotos.store', $alheio), ['foto' => UploadedFile::fake()->image('a.jpg')])
            ->assertForbidden();
    }

    public function test_quem_nao_tem_permissao_nao_ve_a_galeria(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO, ['congregacao_id' => $this->sede->id]);

        $this->actingAs($lider)->get(route('albuns.index'))->assertForbidden();
    }

    public function test_foto_e_recodificada_e_ganha_miniatura(): void
    {
        $album = $this->album();

        $resposta = $this->actingAs($this->secretaria)->postJson(route('albuns.fotos.store', $album), [
            'foto' => UploadedFile::fake()->image('celular.jpg', 3000, 1500),
        ])->assertCreated();

        /** @var AlbumFoto $foto */
        $foto = AlbumFoto::query()->findOrFail($resposta->json('id'));
        $disco = Storage::disk(config('filesystems.default'));

        $this->assertSame(2000, $foto->largura);
        $this->assertSame(1000, $foto->altura);
        $this->assertStringNotContainsString('celular', $foto->caminho);
        $this->assertTrue($disco->exists($foto->caminho));
        $this->assertTrue($disco->exists($foto->caminho_miniatura));
        $this->assertSame(480, getimagesizefromstring((string) $disco->get($foto->caminho_miniatura))[0]);
    }

    public function test_arquivo_que_nao_e_imagem_e_recusado(): void
    {
        $album = $this->album();

        $this->actingAs($this->secretaria)->postJson(route('albuns.fotos.store', $album), [
            'foto' => UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo 1;'),
        ])->assertUnprocessable();

        $this->assertDatabaseCount('album_fotos', 0);
    }

    public function test_foto_de_um_album_nao_abre_pela_rota_de_outro(): void
    {
        $meu = $this->album();
        $outro = $this->album(['titulo' => 'Outro']);
        $foto = $this->foto($outro);

        $this->actingAs($this->secretaria)
            ->get(route('albuns.fotos.arquivo', [$meu, $foto, 'grande']))
            ->assertNotFound();
    }

    public function test_apagar_o_album_leva_os_arquivos(): void
    {
        $album = $this->album();

        $this->actingAs($this->secretaria)->postJson(route('albuns.fotos.store', $album), [
            'foto' => UploadedFile::fake()->image('a.jpg', 100, 100),
        ]);

        /** @var AlbumFoto $foto */
        $foto = AlbumFoto::query()->sole();

        $this->actingAs($this->secretaria)->delete(route('albuns.destroy', $album))->assertRedirect();

        $this->assertFalse(Storage::disk(config('filesystems.default'))->exists($foto->caminho));
        $this->assertDatabaseCount('albuns', 0);
    }

    public function test_evento_ganha_um_album_so(): void
    {
        $evento = Evento::factory()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Retiro']);

        $this->actingAs($this->secretaria)->post(route('eventos.album', $evento))->assertRedirect();
        $this->actingAs($this->secretaria)->post(route('eventos.album', $evento))->assertRedirect();

        $album = Album::query()->sole();

        $this->assertSame($evento->id, $album->evento_id);
        $this->assertSame('Retiro', $album->titulo);
        $this->assertSame($this->sede->id, $album->congregacao_id);
        $this->assertFalse($album->publico);
    }

    public function test_nao_abre_album_em_evento_de_outra_congregacao(): void
    {
        $evento = Evento::factory()->create(['congregacao_id' => $this->filial->id]);

        $this->actingAs($this->secretaria)->post(route('eventos.album', $evento))->assertForbidden();
        $this->assertDatabaseCount('albuns', 0);
    }
}
