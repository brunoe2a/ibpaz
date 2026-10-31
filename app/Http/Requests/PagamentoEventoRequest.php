<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SanitizaCamposDeFicha;
use App\Rules\CpfValido;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * O valor nunca vem do cliente: quem define quanto cobrar é o evento. O CPF só
 * segue para o Mercado Pago e não é gravado.
 */
class PagamentoEventoRequest extends FormRequest
{
    use SanitizaCamposDeFicha;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'metodo' => ['required', Rule::in(['pix', 'cartao'])],
            'cpf' => ['required', 'string', 'digits:11', new CpfValido],
            'token' => ['required_if:metodo,cartao', 'nullable', 'string', 'max:255'],
            'payment_method_id' => ['required_if:metodo,cartao', 'nullable', 'string', 'max:40'],
            'payment_type' => ['required_if:metodo,cartao', 'nullable', Rule::in(['credit_card', 'debit_card'])],
            'email' => ['required_if:metodo,cartao', 'nullable', 'email:rfc', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['cpf' => 'CPF'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['cpf.digits' => 'O CPF deve ter 11 dígitos.'];
    }

    protected function prepareForValidation(): void
    {
        $this->sanitizarFicha(camposDigitos: ['cpf']);
    }
}
