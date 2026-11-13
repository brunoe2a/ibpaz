<?php

namespace App\Http\Resources\Site;

use App\Models\PequenoGrupo;
use App\Models\PgLider;
use App\Support\DiasDaSemana;
use App\Support\NomeCurto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * PG como vitrine. Sem endereco, coordenadas, anfitriao nem contato de lider:
 * quem quer participar fala com a coordenacao.
 *
 * @mixin PequenoGrupo
 */
class PequenoGrupoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'publico' => $this->publico,
            'publico_rotulo' => PequenoGrupo::PUBLICOS[$this->publico] ?? $this->publico,
            'dia_semana' => $this->dia_semana,
            'dia_semana_rotulo' => DiasDaSemana::rotulo($this->dia_semana),
            'horario' => $this->horario === null ? null : substr((string) $this->horario, 0, 5),
            'bairro' => $this->bairro,
            'cidade' => $this->cidade,
            'lideres' => $this->lideres
                ->sortBy(fn (PgLider $l): string => ($l->papel === 'lider' ? '0' : '1').'|'.mb_strtolower($l->membro->nome))
                ->map(fn (PgLider $l): string => NomeCurto::de($l->membro->nome))
                ->filter()
                ->unique()
                ->values()
                ->all(),
        ];
    }
}
