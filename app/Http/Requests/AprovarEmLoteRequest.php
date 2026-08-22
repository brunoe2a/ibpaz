<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Aprovacao em lote — a migracao das 740 fichas depende disto.
 *
 * O teto de 200 por chamada existe para a transacao nao virar um bloqueio
 * longo demais no banco: a tela pagina de 50 em 50 de qualquer forma.
 */
class AprovarEmLoteRequest extends FormRequest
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
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'exists:pre_cadastros,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ids.required' => 'Selecione pelo menos uma ficha para aprovar.',
            'ids.max' => 'Aprove no máximo 200 fichas por vez.',
        ];
    }
}
