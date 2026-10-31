<?php

namespace Tests\Feature\Galeria;

use App\Enums\OrigemVinculoFoto;
use App\Enums\StatusVinculoFoto;
use App\Models\Album;
use App\Models\AlbumFoto;
use App\Models\AlbumFotoMembro;
use App\Models\Congregacao;
use App\Models\Membro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GaleriaPublicaTest extends TestCase
{
    use RefreshDatabase;

    private Album $publicado;

    private Album $privado;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));

        $sede = Congregacao::factory()->sede()->create();

        $this->publicado = Album::query()->create([
            'congregacao_id' => $sede->id, 'titulo' => 'Aberto', 'publico' => true,
        ]);
        $this->privado = Album::query()->create([
            'congregacao_id' => $sede->id, 'titulo' => 'Fechado', 'publico' => false,
        ]);
    }

    private function foto(Album $album): AlbumFoto
    {
        Storage::disk(config('filesystems.default'))->put('g/a.jpg', 'jpeg');
        Storage::disk(config('filesystems.default'))->put('g/m.jpg', 'mini');

        return AlbumFoto::query()->create([
            'album_id' => $album->id,
            'caminho' => 'g/a.jpg',
            'caminho_miniatura' => 'g/m.jpg',
            'largura' => 100,
            'altura' => 100,
            'bytes' => 4,
        ]);
    }

    public function test_lista_so_album_publicado_com_foto(): void
    {
        $this->foto($this->publicado);
        $this->foto($this->privado);

        $this->get(route('galeria.index'))
            ->assertOk()
            ->assertHeader('X-Robots-Tag')
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->component('Publico/Galeria/Index', false)
                ->has('albuns.data', 1)
                ->where('albuns.data.0.titulo', 'Aberto'));
    }

    public function test_album_privado_e_404_pelo_link_e_pela_foto(): void
    {
        $foto = $this->foto($this->privado);

        $this->get(route('galeria.album', $this->privado->slug))->assertNotFound();
        $this->get(route('galeria.foto', [$this->privado->slug, $foto->id, 'grande']))->assertNotFound();
    }

    public function test_foto_de_album_privado_nao_sai_pelo_slug_de_um_publico(): void
    {
        $foto = $this->foto($this->privado);

        $this->get(route('galeria.foto', [$this->publicado->slug, $foto->id, 'grande']))->assertNotFound();
    }

    public function test_foto_publica_sai_sem_sessao_e_com_noindex(): void
    {
        $foto = $this->foto($this->publicado);

        $resposta = $this->get(route('galeria.foto', [$this->publicado->slug, $foto->id, 'miniatura']));

        $resposta->assertOk();
        $resposta->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $resposta->assertCookieMissing(config('session.cookie'));
    }

    public function test_pagina_publica_nunca_diz_quem_esta_na_foto(): void
    {
        $foto = $this->foto($this->publicado);
        $membro = Membro::factory()->create(['nome' => 'Fulana Identificada']);

        AlbumFotoMembro::query()->create([
            'album_foto_id' => $foto->id,
            'membro_id' => $membro->id,
            'origem' => OrigemVinculoFoto::Manual,
            'status' => StatusVinculoFoto::Confirmado,
        ]);

        $this->get(route('galeria.album', $this->publicado->slug))
            ->assertOk()
            ->assertDontSee('Fulana Identificada')
            ->assertSee('og:image', false);
    }
}
