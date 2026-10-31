<?php

namespace App\Http\Requests;

use App\Rules\CongregacaoPermitida;
use Illuminate\Foundation\Http\FormRequest;

class AlbumRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permissao = $this->route('album') === null
            ? 'galeria.cadastrar'
            : 'galeria.editar';

        return $this->user()?->can($permissao) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($this->user())],
            'titulo' => ['required', 'string', 'max:255'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'data_album' => ['nullable', 'date'],
            'publico' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'congregacao_id' => 'congregação',
            'titulo' => 'título',
            'descricao' => 'descrição',
            'data_album' => 'data',
        ];
    }

    /**
     * `data` é reservado no `useForm` do Inertia, daí `data_album` na tela.
     *
     * @return array<string, mixed>
     */
    public function dadosDoAlbum(): array
    {
        $dados = $this->validated();
        $dados['data'] = $dados['data_album'] ?? null;
        unset($dados['data_album']);

        return $dados;
    }
}
