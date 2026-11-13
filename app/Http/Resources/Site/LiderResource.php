<?php

namespace App\Http\Resources\Site;

use App\Models\SiteLider;
use App\Services\ImagemDoSite;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lider como o site o enxerga. Sem `membro_id`: o vinculo com a ficha do
 * membro e interno e nao pode vazar.
 *
 * @mixin SiteLider
 */
class LiderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'cargo' => $this->cargo,
            'descricao' => $this->descricao,
            'foto_url' => app(ImagemDoSite::class)->url($this->foto),
            'instagram' => $this->instagram,
            'ordem' => $this->ordem,
        ];
    }
}
