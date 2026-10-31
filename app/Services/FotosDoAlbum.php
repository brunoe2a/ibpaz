<?php

namespace App\Services;

use App\Models\Album;
use App\Models\AlbumFoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Grava, entrega e apaga as fotos da galeria.
 *
 * O navegador já comprime antes de enviar (`lib/galeria/comprimir-foto.ts`), mas
 * isso é conveniência, não proteção: quem pula a tela chega aqui igual, e o
 * arquivo que vai para o disco é sempre escrito por este servidor.
 *
 * Nenhuma foto tem URL direta. Tudo passa por rota, que decide quem pode ver, e
 * o S3 continua privado. A rota pública serve só álbum publicado, com endereço
 * estável, para o preview do WhatsApp não quebrar quando uma assinatura expirar.
 */
class FotosDoAlbum
{
    public const TAMANHOS = ['grande', 'miniatura'];

    /** Mesmo teto da compressão no navegador. */
    private const LADO_GRANDE = 2000;

    private const LADO_MINIATURA = 480;

    private const QUALIDADE_GRANDE = 82;

    private const QUALIDADE_MINIATURA = 72;

    public function __construct(
        private readonly RecodificadorDeImagem $recodificador,
    ) {}

    /** Devolve null se o arquivo não for uma imagem que dê para abrir. */
    public function guardar(Album $album, UploadedFile $arquivo, ?User $enviadaPor): ?AlbumFoto
    {
        $origem = $arquivo->getRealPath();

        $grande = $this->recodificador->recodificar($origem, self::LADO_GRANDE, self::QUALIDADE_GRANDE);
        $miniatura = $this->recodificador->recodificar($origem, self::LADO_MINIATURA, self::QUALIDADE_MINIATURA);

        if ($grande === null || $miniatura === null) {
            return null;
        }

        $base = trim((string) config('ibpaz.storage.prefixo'), '/')."/galeria/{$album->id}/".Str::random(40);
        $caminho = "{$base}.jpg";
        $caminhoMiniatura = "{$base}-miniatura.jpg";

        $disco = Storage::disk($this->disco());

        if (! $disco->put($caminho, $grande['bytes'])) {
            return null;
        }

        if (! $disco->put($caminhoMiniatura, $miniatura['bytes'])) {
            $disco->delete($caminho);

            return null;
        }

        return AlbumFoto::query()->create([
            'album_id' => $album->id,
            'caminho' => $caminho,
            'caminho_miniatura' => $caminhoMiniatura,
            'largura' => $grande['largura'],
            'altura' => $grande['altura'],
            'bytes' => strlen($grande['bytes']),
            'enviada_por' => $enviadaPor?->id,
        ]);
    }

    public function apagar(AlbumFoto $foto): void
    {
        Storage::disk($this->disco())->delete([$foto->caminho, $foto->caminho_miniatura]);

        $foto->delete();
    }

    /** O arquivo sai antes da linha: `cascade` no banco deixaria órfãos no S3. */
    public function apagarDoAlbum(Album $album): void
    {
        $album->fotos()->each(fn (AlbumFoto $foto) => $this->apagar($foto));
    }

    public function responder(AlbumFoto $foto, string $tamanho, bool $publica): StreamedResponse
    {
        $caminho = $tamanho === 'miniatura' ? $foto->caminho_miniatura : $foto->caminho;

        return Storage::disk($this->disco())->response($caminho, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => ($publica ? 'public' : 'private').', max-age=86400',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
    }

    private function disco(): string
    {
        return (string) config('filesystems.default');
    }
}
