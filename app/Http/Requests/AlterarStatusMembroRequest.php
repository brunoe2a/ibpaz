<?php

namespace App\Http\Requests;

use App\Enums\StatusMembro;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Mudanca de status pede motivo e data — e o que transforma um campo `status`
 * numa linha do tempo que alguem consegue auditar depois.
 */
class AlterarStatusMembroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('membros.editar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(StatusMembro::class)],
            'data_mudanca' => ['required', 'date', 'before_or_equal:today'],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo.required' => 'Informe o motivo da mudança de status — ele fica no histórico do membro.',
            'data_mudanca.before_or_equal' => 'A data da mudança não pode ser no futuro.',
        ];
    }
}
