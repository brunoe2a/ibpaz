<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VisitantePublicoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'celular' => preg_replace('/\D/', '', (string) $this->input('celular')) ?: null,
        ]);
    }

    /** @return array<string, array<int, ValidationRule|string|object>> */
    public function rules(): array
    {
        return [
            'congregacao_id' => [
                'required',
                'integer',
                Rule::exists('congregacoes', 'id')->where('ativa', true)->whereNull('deleted_at'),
            ],
            'nome' => ['required', 'string', 'max:255'],
            'celular' => ['nullable', 'digits_between:10,11'],
            'email' => ['nullable', 'email', 'max:255'],
            'bairro' => ['nullable', 'string', 'max:255'],
            'como_conheceu' => ['nullable', 'string', 'max:255'],
            'aceita_contato' => ['boolean'],
            'consentimento' => ['accepted'],
            // Campo escondido: pessoa nao preenche, robo sim.
            'site' => ['nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['consentimento.accepted' => 'Precisamos da sua autorização para guardar estes dados.'];
    }
}
