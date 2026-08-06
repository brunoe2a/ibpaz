<?php

namespace App\Http\Requests;

use App\Enums\StatusEvento;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permissao = $this->route('evento') === null
            ? 'eventos.cadastrar'
            : 'eventos.editar';

        return $this->user()?->can($permissao) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($this->user())],
            'nome' => ['required', 'string', 'max:255'],
            'data_inicio' => ['required', 'date'],
            'data_fim' => ['required', 'date', 'after_or_equal:data_inicio'],
            'local' => ['nullable', 'string', 'max:255'],
            'departamento_id' => [
                'nullable', 'integer',
                new PertenceAMesmaCongregacao(
                    'departamentos',
                    $this->congregacaoAlvo(),
                    'O departamento promotor é de outra congregação.',
                ),
            ],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::enum(StatusEvento::class)],
            // 0 = gratuito. Nunca null: "não sei o preço" não é um estado válido.
            'valor_inscricao' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'vagas' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'congregacao_id' => 'congregação',
            'data_inicio' => 'data de início',
            'data_fim' => 'data de término',
            'departamento_id' => 'departamento promotor',
            'valor_inscricao' => 'valor da inscrição',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'data_fim.after_or_equal' => 'O término não pode ser antes do início.',
        ];
    }

    private function congregacaoAlvo(): ?int
    {
        $valor = $this->input('congregacao_id');

        return $valor === null || $valor === '' ? null : (int) $valor;
    }
}
