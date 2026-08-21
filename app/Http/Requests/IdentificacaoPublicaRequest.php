<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SanitizaCamposDeFicha;
use App\Rules\CpfValido;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A porta de entrada do link publico.
 *
 * Valida **forma**, nunca existencia: dizer "este CPF nao esta cadastrado"
 * seria entregar de graca a informacao que o desenho inteiro protege. CPF com
 * digito verificador errado e recusado porque ai nao ha o que proteger — e
 * campo mal preenchido, nao consulta.
 */
class IdentificacaoPublicaRequest extends FormRequest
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
            'cpf' => ['required', 'string', 'digits:11', new CpfValido],
            'data_nascimento' => ['required', 'date', 'before:today', 'after:1900-01-01'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['cpf' => 'CPF', 'data_nascimento' => 'data de nascimento'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cpf.digits' => 'O CPF deve ter 11 dígitos.',
            'data_nascimento.before' => 'A data de nascimento precisa ser anterior a hoje.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->sanitizarFicha(camposDigitos: ['cpf']);
    }
}
