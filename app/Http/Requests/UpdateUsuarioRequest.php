<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\CongregacaoPermitida;
use App\Support\Permissoes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('usuarios.editar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $usuario = $this->route('usuario');
        $usuarioId = $usuario instanceof User ? $usuario->getKey() : null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($usuarioId)->whereNull('deleted_at'),
            ],
            // Senha e opcional na edicao: em branco significa "mantem a atual".
            'password' => ['nullable', 'confirmed', Password::min(8)->letters()->numbers()->mixedCase()],
            'papel' => ['required', 'string', Rule::in(Permissoes::PAPEIS)],
            'congregacao_id' => ['nullable', 'integer', new CongregacaoPermitida($this->user())],
            'ativo' => ['boolean'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remover_foto' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nome',
            'email' => 'e-mail',
            'password' => 'senha',
            'papel' => 'perfil de acesso',
            'congregacao_id' => 'congregação',
            'foto' => 'foto',
        ];
    }
}
