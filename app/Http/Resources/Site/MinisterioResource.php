<?php

namespace App\Http\Resources\Site;

use App\Models\Departamento;
use App\Models\DepartamentoLider;
use App\Services\ImagemDoSite;
use App\Support\NomeCurto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Departamento como vitrine de ministerio. Lider sai so com nome curto e cargo:
 * sem telefone, e-mail nem id do membro.
 *
 * @mixin Departamento
 */
class MinisterioResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'rotulo' => $this->site_rotulo,
            'publico' => $this->site_publico,
            'lema' => $this->site_lema,
            // Nunca a `descricao` interna: ela e escrita para a secretaria, nao para o site.
            'descricao' => $this->site_descricao,
            'horario' => $this->site_horario,
            'imagem_url' => app(ImagemDoSite::class)->url($this->site_imagem),
            'ordem' => $this->site_ordem,
            'lideres' => $this->lideres
                ->map(fn (DepartamentoLider $lider): array => [
                    'nome' => NomeCurto::de($lider->nome()),
                    'cargo' => $lider->cargo,
                ])
                ->filter(fn (array $lider): bool => $lider['nome'] !== '')
                ->values()
                ->all(),
        ];
    }
}
