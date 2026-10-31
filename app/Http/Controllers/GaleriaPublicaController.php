<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Models\AlbumFoto;
use App\Services\FotosDoAlbum;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Galeria aberta, com o link que vai para o site da igreja.
 *
 * Só aparece álbum publicado, e daqui nunca sai quem está em cada foto: as
 * marcações são da equipe e do próprio membro. Sem lugar no Google: quem chega é
 * quem recebeu o link, e a foto é de pessoas, muitas delas crianças.
 */
class GaleriaPublicaController extends Controller
{
    public function __construct(
        private readonly FotosDoAlbum $fotos,
    ) {}

    public function index(): Response
    {
        $albuns = Album::query()
            ->publicos()
            ->whereHas('fotos')
            ->withCount('fotos')
            ->withMin('fotos', 'id')
            ->orderByRaw('data IS NULL')
            ->orderByDesc('data')
            ->orderByDesc('id')
            ->paginate(12)
            ->through(fn (Album $album): array => [
                'titulo' => $album->titulo,
                'slug' => $album->slug,
                'data' => $album->data?->format('Y-m-d'),
                'total_fotos' => $album->fotos_count,
                'capa_url' => route('galeria.foto', [$album->slug, $album->idDaCapa(), 'miniatura']),
            ]);

        return Inertia::render('Publico/Galeria/Index', ['albuns' => $albuns])
            ->withViewData(['seo' => [
                'titulo' => 'Galeria de fotos',
                'descricao' => 'Fotos dos cultos e eventos da Igreja Batista da Paz.',
                'url' => route('galeria.index'),
            ]]);
    }

    public function album(Album $album): Response
    {
        abort_unless($album->publico, 404);

        $album->loadMin('fotos', 'id');
        $capa = $album->idDaCapa();

        $fotos = $album->fotos()
            ->paginate(48)
            ->through(fn (AlbumFoto $foto): array => [
                'id' => $foto->id,
                'miniatura_url' => route('galeria.foto', [$album->slug, $foto->id, 'miniatura']),
                'grande_url' => route('galeria.foto', [$album->slug, $foto->id, 'grande']),
            ]);

        return Inertia::render('Publico/Galeria/Show', [
            'album' => [
                'titulo' => $album->titulo,
                'descricao' => $album->descricao,
                'data' => $album->data?->format('Y-m-d'),
            ],
            'fotos' => $fotos,
        ])->withViewData(['seo' => [
            'titulo' => $album->titulo,
            'descricao' => Str::limit((string) ($album->descricao ?? 'Fotos da Igreja Batista da Paz.'), 150),
            'url' => route('galeria.album', $album->slug),
            'imagem' => $capa === null ? null : route('galeria.foto', [$album->slug, $capa, 'grande']),
        ]]);
    }

    /**
     * Fora do grupo `web`: são dezenas de requisições por página, e nenhuma
     * precisa de sessão. Por isso os parâmetros chegam crus, sem route binding.
     */
    public function foto(string $slug, int $foto, string $tamanho): StreamedResponse
    {
        $album = Album::query()->publicos()->where('slug', $slug)->firstOrFail();

        /** @var AlbumFoto $arquivo */
        $arquivo = $album->fotos()->findOrFail($foto);

        return $this->fotos->responder($arquivo, $tamanho, true);
    }
}
