<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Entrada de um participante num departamento.
 *
 * A autorização de "posso mexer neste departamento?" é do controller, porque
 * depende do departamento da rota (líder só cuida dos próprios).
 */
class ParticipanteDepartamentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('departamentos.editar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'membro_id' => ['required', 'integer', 'exists:membros,id'],
            'data_entrada' => ['required', 'date', 'before_or_equal:today'],
            'funcao' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'membro_id' => 'membro',
            'data_entrada' => 'data de entrada',
            'funcao' => 'função',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'data_entrada.before_or_equal' => 'A data de entrada não pode ser no futuro.',
        ];
    }
}
