<?php

namespace App\Http\Requests;

use App\Enums\StatusTurmaBatismo;
use App\Rules\CongregacaoPermitida;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TurmaBatismoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permissao = $this->route('turma') === null
            ? 'batismo.cadastrar'
            : 'batismo.editar';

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
            'data_inicio' => ['nullable', 'date'],
            'data_fim' => ['nullable', 'date', 'after_or_equal:data_inicio'],
            'professor' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::enum(StatusTurmaBatismo::class)],
            'observacoes' => ['nullable', 'string', 'max:2000'],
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
}
