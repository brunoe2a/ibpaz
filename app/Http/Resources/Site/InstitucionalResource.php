<?php

namespace App\Http\Resources\Site;

use App\Models\Congregacao;
use App\Models\SiteConfiguracao;
use App\Services\ImagemDoSite;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O que o site precisa para montar as paginas institucionais de uma congregacao.
 * Endereco, telefone e e-mail vem da `Congregacao`; o resto, da configuracao
 * do site. Sem configuracao cadastrada, todos os campos do site saem nulos/vazios.
 *
 * @mixin Congregacao
 */
class InstitucionalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $configuracao = $this->siteConfiguracao ?? new SiteConfiguracao;

        return [
            'congregacao' => [
                'id' => $this->id,
                'nome' => $this->nome,
                'tipo' => $this->tipo->value,
            ],
            'contato' => [
                'endereco' => $this->endereco,
                'bairro' => $this->bairro,
                'cidade' => $this->cidade,
                'estado' => $this->estado,
                'cep' => $this->cep,
                'endereco_completo' => $this->enderecoCompleto(),
                'telefone' => $this->telefone,
                'whatsapp' => $configuracao->whatsapp,
                'email' => $this->email,
                'mapa_url' => $configuracao->mapa_url,
                'latitude' => $configuracao->latitude === null ? null : (float) $configuracao->latitude,
                'longitude' => $configuracao->longitude === null ? null : (float) $configuracao->longitude,
            ],
            'redes' => [
                'instagram' => $configuracao->instagram_url,
                'facebook' => $configuracao->facebook_url,
                'youtube' => $configuracao->youtube_url,
                'grupo_whatsapp' => $configuracao->grupo_whatsapp_url,
            ],
            'quem_somos' => [
                'apresentacao' => $configuracao->apresentacao,
                'missao' => $configuracao->missao,
                'visao' => $configuracao->visao,
                'valores' => $configuracao->valores ?? [],
            ],
            'notas' => $configuracao->notas ?? [],
            'doacao' => [
                'pix_tipo' => $configuracao->pix_tipo,
                'pix_chave' => $configuracao->pix_chave,
                'recebedor' => $configuracao->pix_recebedor,
                'cnpj' => $configuracao->cnpj,
                'qr_code_url' => app(ImagemDoSite::class)->url($configuracao->pix_qr_imagem),
                // O formulario de contribuicao online e da igreja como um todo,
                // entao so a sede o oferece.
                'contribuicao_online_url' => $this->ehSede() ? route('contribuicao.formulario') : null,
            ],
            'pequenos_grupos' => [
                'coordenacao_nome' => $configuracao->pg_coordenacao_nome,
                'coordenacao_whatsapp' => $configuracao->pg_coordenacao_whatsapp,
                'texto' => $configuracao->pg_texto,
            ],
        ];
    }

    private function enderecoCompleto(): ?string
    {
        $cidade = trim(implode(' - ', array_filter([$this->cidade, $this->estado])));
        $partes = array_filter([$this->endereco, $this->bairro, $cidade]);

        if ($this->cep !== null && $this->cep !== '') {
            $digitos = preg_replace('/\D/', '', $this->cep) ?? '';
            $partes[] = 'CEP '.(strlen($digitos) === 8 ? substr($digitos, 0, 5).'-'.substr($digitos, 5) : $this->cep);
        }

        return $partes === [] ? null : implode(', ', $partes);
    }
}
