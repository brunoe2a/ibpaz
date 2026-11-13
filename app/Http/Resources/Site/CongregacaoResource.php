<?php

namespace App\Http\Resources\Site;

use App\Models\Congregacao;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Congregacao como o site enxerga: sem telefone, e-mail ou pastor.
 *
 * @mixin Congregacao
 */
class CongregacaoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'tipo' => $this->tipo->value,
            'cidade' => $this->cidade,
            'estado' => $this->estado,
        ];
    }
}
