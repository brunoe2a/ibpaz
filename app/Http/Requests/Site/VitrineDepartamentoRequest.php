<?php

namespace App\Http\Requests\Site;

use App\Models\Departamento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VitrineDepartamentoRequest extends FormRequest
{
    /**
     * Vitrine e conteudo do site: quem publica e quem tem `site.editar` (a secretaria),
     * nao quem cuida do departamento. O alcance da congregacao fica no controller.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('site.editar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $departamento = $this->route('departamento');

        return [
            'exibir_no_site' => ['required', 'boolean'],
            'site_rotulo' => ['nullable', 'string', 'max:40'],
            'site_publico' => ['nullable', 'string', 'max:40'],
            'site_lema' => ['nullable', 'string', 'max:120'],
            'site_horario' => ['nullable', 'string', 'max:120'],
            'site_descricao' => ['nullable', 'string', 'max:600'],
            'site_ordem' => ['nullable', 'integer', 'between:0,65535'],
            'site_imagem' => ['nullable', 'image', 'max:8192'],
            'remover_imagem' => ['nullable', 'boolean'],
            'lideres' => ['nullable', 'array', 'max:10'],
            // Cargo so de lider deste departamento: id alheio nao pode ser alterado por aqui.
            'lideres.*.id' => [
                'required', 'integer',
                Rule::exists('departamento_lideres', 'id')
                    ->where('departamento_id', $departamento instanceof Departamento ? $departamento->id : 0),
            ],
            'lideres.*.cargo' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'exibir_no_site' => 'mostrar no site',
            'site_rotulo' => 'rótulo',
            'site_publico' => 'público',
            'site_horario' => 'horário',
            'site_descricao' => 'descrição no site',
            'site_ordem' => 'ordem',
            'site_imagem' => 'imagem',
            'lideres.*.cargo' => 'cargo',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['lideres.*.id.exists' => 'Este líder não pertence ao departamento.'];
    }

    /**
     * Colunas da vitrine, sem imagem (tratada pelo controller).
     *
     * @return array<string, mixed>
     */
    public function dadosDaVitrine(): array
    {
        $dados = $this->safe()->only([
            'exibir_no_site', 'site_rotulo', 'site_publico', 'site_lema', 'site_horario', 'site_descricao', 'site_ordem',
        ]);
        $dados['exibir_no_site'] = (bool) $dados['exibir_no_site'];

        if (array_key_exists('site_ordem', $dados)) {
            $dados['site_ordem'] = (int) $dados['site_ordem'];
        }

        // Texto em branco vira null: a API nao entrega string vazia.
        foreach (['site_rotulo', 'site_publico', 'site_lema', 'site_horario', 'site_descricao'] as $campo) {
            if (array_key_exists($campo, $dados) && trim((string) $dados[$campo]) === '') {
                $dados[$campo] = null;
            }
        }

        return $dados;
    }
}
