<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Imagens que o site institucional exibe (banner, lideranca, ministerio, QR do PIX).
 *
 * Tudo passa pelo recodificador e vira JPEG novo com nome UUID, servido pelo
 * proprio backend em `api.site.imagem`. O site nunca recebe URL do bucket.
 */
class ImagemDoSite
{
    public function __construct(private readonly RecodificadorDeImagem $recodificador) {}

    /**
     * Devolve o UUID da imagem gravada, ou null se o arquivo nao for imagem
     * legivel ou a gravacao falhar.
     */
    public function guardar(UploadedFile $arquivo, int $ladoMaximo = 1920): ?string
    {
        $jpeg = $this->recodificador->recodificar($arquivo->getRealPath(), $ladoMaximo, 82);

        if ($jpeg === null) {
            return null;
        }

        $uuid = (string) Str::uuid();

        if (! Storage::put(self::caminho($uuid), $jpeg['bytes'])) {
            return null;
        }

        return $uuid;
    }

    /**
     * Sem arquivo novo, ou se a gravacao falhar, o anterior fica: melhor uma
     * imagem desatualizada do que nenhuma. So apaga o antigo depois de gravar o novo.
     */
    public function substituir(?UploadedFile $nova, ?string $anterior, int $ladoMaximo = 1920): ?string
    {
        if ($nova === null) {
            return $anterior;
        }

        $uuid = $this->guardar($nova, $ladoMaximo);

        if ($uuid === null) {
            return $anterior;
        }

        $this->apagar($anterior);

        return $uuid;
    }

    public function apagar(?string $uuid): void
    {
        if ($uuid === null || $uuid === '') {
            return;
        }

        Storage::delete(self::caminho($uuid));
    }

    public function url(?string $uuid): ?string
    {
        if ($uuid === null || $uuid === '') {
            return null;
        }

        return route('api.site.imagem', $uuid);
    }

    public static function caminho(string $uuid): string
    {
        return trim((string) config('ibpaz.storage.prefixo'), '/')."/site/{$uuid}.jpg";
    }
}
