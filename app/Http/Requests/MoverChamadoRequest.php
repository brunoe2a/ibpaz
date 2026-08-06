<?php

namespace App\Http\Requests;

use App\Enums\StatusChamado;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Mudança de status de um chamado.
 *
 * Concluir exige `data_conclusao`; cancelar exige motivo. Custo é sempre
 * opcional — nem toda manutenção passa pela tesouraria.
 */
class MoverChamadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manutencao.editar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $destino = $this->input('status');

        return [
            'status' => ['required', Rule::enum(StatusChamado::class)],
            'data_conclusao' => [
                Rule::requiredIf(fn (): bool => $destino === StatusChamado::Concluido->value),
                'nullable', 'date', 'before_or_equal:today',
            ],
            'observacao' => [
                Rule::requiredIf(fn (): bool => $destino === StatusChamado::Cancelado->value),
                'nullable', 'string', 'max:1000',
            ],
            'custo' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'data_conclusao' => 'data de conclusão',
            'observacao' => 'observação',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'data_conclusao.required' => 'Informe a data de conclusão para fechar o chamado.',
            'data_conclusao.before_or_equal' => 'A conclusão não pode ser no futuro.',
            'observacao.required' => 'Informe o motivo do cancelamento.',
        ];
    }
}
