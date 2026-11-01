<?php

namespace App\Http\Requests;

use App\Enums\Sexo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CampanhaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, ValidationRule|string|object>> */
    public function rules(): array
    {
        return [
            'canal' => ['required', Rule::in(['email', 'whatsapp'])],
            'whatsapp_conexao_id' => [
                Rule::requiredIf($this->input('canal') === 'whatsapp'),
                'nullable',
                'integer',
                Rule::exists('whatsapp_conexoes', 'id')->where('ativa', true)->whereNull('deleted_at'),
            ],
            'assunto' => ['required', 'string', 'max:200'],
            'corpo' => ['required', 'string', 'max:200000'],
            'publico' => ['required', 'array'],
            'publico.congregacao_id' => ['nullable', 'integer'],
            'publico.departamento_ids' => ['array'],
            'publico.departamento_ids.*' => ['integer'],
            'publico.pg_id' => ['nullable', 'integer'],
            'publico.pg_regiao_id' => ['nullable', 'integer'],
            'publico.pg_lideres' => ['boolean'],
            'publico.pg_supervisores' => ['boolean'],
            'publico.ebd_classe_id' => ['nullable', 'integer'],
            'publico.ebd_professores' => ['boolean'],
            'publico.sexo' => ['nullable', Rule::enum(Sexo::class)],
            'publico.idade_min' => ['nullable', 'integer', 'min:0', 'max:120'],
            'publico.idade_max' => ['nullable', 'integer', 'min:0', 'max:120'],
            'publico.aniversariantes_mes' => ['boolean'],
            'publico.incluir_membros' => ['boolean'],
            'publico.incluir_visitantes' => ['boolean'],
            'publico.incluir_congregados' => ['boolean'],
        ];
    }
}
