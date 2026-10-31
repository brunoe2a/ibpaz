<?php

namespace App\Http\Requests;

use App\Enums\Sexo;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VisitanteRequest extends FormRequest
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
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($this->user())],
            'nome' => ['required', 'string', 'max:255'],
            'sexo' => ['nullable', Rule::enum(Sexo::class)],
            'data_nascimento' => ['nullable', 'date', 'before_or_equal:today'],
            'celular' => ['nullable', 'digits_between:10,11'],
            'email' => ['nullable', 'email', 'max:255'],
            'bairro' => ['nullable', 'string', 'max:255'],
            'cidade' => ['nullable', 'string', 'max:255'],
            'como_conheceu' => ['nullable', 'string', 'max:255'],
            'convidado_por_membro_id' => [
                'nullable',
                'integer',
                new PertenceAMesmaCongregacao('membros', $this->integer('congregacao_id')),
            ],
            'igreja_de_origem' => ['nullable', 'string', 'max:255'],
            'aceita_contato' => ['boolean'],
            'observacoes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
