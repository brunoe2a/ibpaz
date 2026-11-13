<?php

namespace App\Http\Controllers\Site\Api;

use App\Http\Controllers\Controller;
use App\Services\ImagemDoSite;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImagemController extends Controller
{
    /**
     * `<img src>` nao manda Authorization, entao a rota fica fora do token; o
     * UUID imprevisivel e o `whereUuid` da rota fazem o papel de controle.
     */
    public function __invoke(string $uuid): StreamedResponse
    {
        $caminho = ImagemDoSite::caminho($uuid);

        abort_unless(Storage::exists($caminho), 404);

        return Storage::response($caminho, headers: [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
