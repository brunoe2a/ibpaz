<?php

namespace App\Http\Resources\Site;

use App\Models\SiteBanner;
use App\Services\ImagemDoSite;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SiteBanner */
class BannerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rotulo' => $this->rotulo,
            'titulo' => $this->titulo,
            'texto' => $this->texto,
            'botao_texto' => $this->botao_texto,
            'botao_url' => $this->botao_url,
            'imagem_url' => app(ImagemDoSite::class)->url($this->imagem),
            'ordem' => $this->ordem,
        ];
    }
}
