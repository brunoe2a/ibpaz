<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Recusa de proposta — o motivo e obrigatorio.
 *
 * Recusa sem motivo vira mistério na fila daqui a seis meses, quando alguem
 * perguntar por que a ficha de fulano nunca entrou.
 */
class RecusarPreCadastroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pre-cadastros.editar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'motivo_recusa' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['motivo_recusa' => 'motivo da recusa'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo_recusa.required' => 'Informe por que a ficha está sendo recusada.',
        ];
    }
}
