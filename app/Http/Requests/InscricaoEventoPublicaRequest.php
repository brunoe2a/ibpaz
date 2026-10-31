<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SanitizaCamposDeFicha;
use App\Models\Evento;
use App\Support\IdentidadeDoInscrito;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InscricaoEventoPublicaRequest extends FormRequest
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
        /** @var Evento $evento */
        $evento = $this->route('evento');
        $visitante = IdentidadeDoInscrito::daSessao($this, $evento)?->membroId === null;

        return [
            'nome' => [Rule::requiredIf($visitante), 'nullable', 'string', 'min:3', 'max:255'],
            'telefone' => [Rule::requiredIf($visitante), 'nullable', 'string', 'digits_between:10,11'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'consentimento' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['email' => 'e-mail'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'telefone.digits_between' => 'Informe o telefone com DDD.',
            'consentimento.accepted' => 'Precisamos do seu aceite para registrar a inscrição.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->sanitizarFicha(camposDigitos: ['telefone']);
    }
}
