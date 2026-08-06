<?php

namespace App\Http\Requests;

use App\Rules\CongregacaoPermitida;
use App\Support\Permissoes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('usuarios.cadastrar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->whereNull('deleted_at')],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()->mixedCase()],
            'papel' => ['required', 'string', Rule::in(Permissoes::PAPEIS)],
            'congregacao_id' => ['nullable', 'integer', new CongregacaoPermitida($this->user())],
            'ativo' => ['boolean'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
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
