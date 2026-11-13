<?php

namespace App\Http\Requests\Site;

use App\Models\SiteBanner;
use App\Rules\CongregacaoPermitida;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class BannerRequest extends FormRequest
{
    /**
     * O banner de outra congregacao nao e alcancavel: 403 antes de validar,
     * senao o formulario invalido revelaria que o registro existe.
     */
    public function authorize(): bool
    {
        $usuario = $this->user();
        $banner = $this->route('banner');

        if ($banner instanceof SiteBanner) {
            return ($usuario?->can('site.editar') ?? false) && $usuario->alcancaCongregacao($banner->congregacao_id);
        }

        return $usuario?->can('site.cadastrar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $existente = $this->route('banner') instanceof SiteBanner;

        return [
            'congregacao_id' => $existente
                ? ['prohibited']
                : ['required', 'integer', new CongregacaoPermitida($this->user())],
            'rotulo' => ['nullable', 'string', 'max:60'],
            'titulo' => ['required', 'string', 'max:120'],
            'texto' => ['nullable', 'string', 'max:300'],
            'botao_texto' => ['nullable', 'string', 'max:40'],
            'botao_url' => ['nullable', 'string', 'max:255', $this->urlOuCaminho(...)],
            'imagem' => [$existente ? 'nullable' : 'required', 'image', 'max:8192'],
            'ordem' => ['nullable', 'integer', 'between:0,65535'],
            'ativo' => ['nullable', 'boolean'],
            'inicio_em' => ['nullable', 'date'],
            'fim_em' => ['nullable', 'date', 'after_or_equal:inicio_em'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'congregacao_id' => 'congregação',
            'rotulo' => 'rótulo',
            'titulo' => 'título',
            'botao_texto' => 'texto do botão',
            'botao_url' => 'link do botão',
            'imagem' => 'imagem',
            'inicio_em' => 'início',
            'fim_em' => 'fim',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'imagem.required' => 'Envie a imagem do banner.',
            'fim_em.after_or_equal' => 'O fim não pode ser antes do início.',
        ];
    }

    /**
     * Link do botao: URL http(s) completa ou caminho do proprio site (`/pgs`).
     * `javascript:` e `//dominio` (que o navegador trata como outro site) ficam de fora.
     */
    private function urlOuCaminho(string $atributo, mixed $valor, Closure $falhar): void
    {
        $texto = (string) $valor;

        if (str_starts_with($texto, '/')) {
            if (str_starts_with($texto, '//') || str_contains($texto, '\\') || preg_match('/[\x00-\x20]/', $texto) === 1) {
                $falhar('Informe um endereço completo (https://...) ou um caminho do site, como /pgs.');
            }

            return;
        }

        if (! preg_match('#^https?://[^\s]+$#i', $texto) || filter_var($texto, FILTER_VALIDATE_URL) === false) {
            $falhar('Informe um endereço completo (https://...) ou um caminho do site, como /pgs.');
        }
    }

    /**
     * Campos de coluna, sem a imagem (tratada pelo controller).
     *
     * @return array<string, mixed>
     */
    public function dadosDoBanner(): array
    {
        $dados = $this->safe()->except(['imagem']);
        // Campo ausente nao muda nada; o padrao do banco cobre o cadastro.
        if (array_key_exists('ordem', $dados)) {
            $dados['ordem'] = (int) $dados['ordem'];
        }

        if (array_key_exists('ativo', $dados)) {
            $dados['ativo'] = (bool) $dados['ativo'];
        }

        return $dados;
    }
}
