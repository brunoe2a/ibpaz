<?php

namespace App\Http\Requests\Site;

use App\Models\SiteLider;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use Illuminate\Foundation\Http\FormRequest;

class LiderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = $this->user();
        $lider = $this->route('lider');

        if ($lider instanceof SiteLider) {
            return ($usuario?->can('site.editar') ?? false) && $usuario->alcancaCongregacao($lider->congregacao_id);
        }

        return $usuario?->can('site.cadastrar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $lider = $this->route('lider');
        $congregacao = $lider instanceof SiteLider ? $lider->congregacao_id : $this->integer('congregacao_id');

        return [
            'congregacao_id' => $lider instanceof SiteLider
                ? ['prohibited']
                : ['required', 'integer', new CongregacaoPermitida($this->user())],
            'membro_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('membros', $congregacao ?: null)],
            'nome' => ['required', 'string', 'max:150'],
            'cargo' => ['required', 'string', 'max:80'],
            'descricao' => ['nullable', 'string', 'max:300'],
            'foto' => ['nullable', 'image', 'max:8192'],
            'instagram' => ['nullable', 'string', 'max:61', 'regex:/^@?[A-Za-z0-9._]+$/'],
            'ordem' => ['nullable', 'integer', 'between:0,65535'],
            'ativo' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'congregacao_id' => 'congregação',
            'membro_id' => 'membro',
            'descricao' => 'descrição',
            'foto' => 'foto',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['instagram.regex' => 'Informe só o usuário do Instagram, como @ibpaz.'];
    }

    /**
     * Campos de coluna, sem a foto (tratada pelo controller). O `@` do
     * Instagram nao e guardado: o site monta o link a partir do usuario.
     *
     * @return array<string, mixed>
     */
    public function dadosDoLider(): array
    {
        $dados = $this->safe()->except(['foto']);
        // Campo ausente nao muda nada; o padrao do banco cobre o cadastro.
        if (array_key_exists('ordem', $dados)) {
            $dados['ordem'] = (int) $dados['ordem'];
        }

        if (array_key_exists('ativo', $dados)) {
            $dados['ativo'] = (bool) $dados['ativo'];
        }

        if (isset($dados['instagram'])) {
            $dados['instagram'] = ltrim((string) $dados['instagram'], '@');
        }

        return $dados;
    }
}
