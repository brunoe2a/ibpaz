<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * "Registrar batismo" — individual ou em lote na turma.
 */
class RegistrarBatismoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('batismo.editar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'batismo_local' => ['required', 'string', 'max:255'],
            'batismo_data' => ['required', 'date', 'before_or_equal:today'],
            // Só no lote: quem da turma será batizado.
            'candidatos' => ['array'],
            'candidatos.*' => ['integer', 'exists:candidatos_batismo,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'batismo_local' => 'local do batismo',
            'batismo_data' => 'data do batismo',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'batismo_data.before_or_equal' => 'A data do batismo não pode ser no futuro.',
        ];
    }
}
