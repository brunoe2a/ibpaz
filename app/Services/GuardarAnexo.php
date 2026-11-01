<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** PDF vai como veio. Imagem e regravada antes do disco: so os pixels sobrevivem. */
class GuardarAnexo
{
    public function __construct(
        private readonly ArquivoDoSistema $arquivos,
        private readonly RecodificadorDeImagem $recodificador,
    ) {}

    public function guardar(UploadedFile $arquivo, string $pasta): ?string
    {
        if ($arquivo->getMimeType() === 'application/pdf') {
            return $this->arquivos->guardar($arquivo, $pasta);
        }

        $imagem = $this->recodificador->recodificar($arquivo->getRealPath(), 1600, 82);

        if ($imagem === null) {
            return null;
        }

        $caminho = trim((string) config('ibpaz.storage.prefixo'), '/')."/{$pasta}/".Str::uuid()->toString().'.jpg';

        return Storage::put($caminho, $imagem['bytes']) ? $caminho : null;
    }
}
