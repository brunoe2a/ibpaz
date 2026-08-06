<?php

namespace App\Http\Requests;

use App\Models\Departamento;
use App\Rules\PertenceAMesmaCongregacao;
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
            // Só membros da mesma congregação do departamento. `exists` sozinho
            // deixaria pendurar um membro da Filial B num departamento da
            // Filial A — a tela não oferece a opção, mas a tela não autoriza.
            'membro_id' => [
                'required', 'integer',
                new PertenceAMesmaCongregacao(
                    'membros',
                    $this->congregacaoDoDepartamento(),
                    'Este membro é de outra congregação.',
                ),
            ],
            'data_entrada' => ['required', 'date', 'before_or_equal:today'],
            'funcao' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Congregação do departamento que está na rota. */
    private function congregacaoDoDepartamento(): ?int
    {
        $departamento = $this->route('departamento');

        return $departamento instanceof Departamento
            ? (int) $departamento->congregacao_id
            : null;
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
