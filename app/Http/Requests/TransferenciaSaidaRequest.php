<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SanitizaCamposDeFicha;
use Illuminate\Foundation\Http\FormRequest;

class TransferenciaSaidaRequest extends FormRequest
{
    use SanitizaCamposDeFicha;

    public function authorize(): bool
    {
        return $this->user()?->can('transferencias.cadastrar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'igreja_destino' => ['required', 'string', 'max:255'],
            'cidade_destino' => ['nullable', 'string', 'max:255'],
            'estado_destino' => ['nullable', 'string', 'size:2'],
            'data_transferencia' => ['required', 'date', 'before_or_equal:today'],
            'observacoes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'igreja_destino' => 'igreja de destino',
            'cidade_destino' => 'cidade de destino',
            'estado_destino' => 'estado de destino',
            'data_transferencia' => 'data da transferência',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'data_transferencia.before_or_equal' => 'A data da transferência não pode ser no futuro.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->sanitizarFicha(camposUf: ['estado_destino']);
    }
}
