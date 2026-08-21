<?php

namespace App\Http\Requests;

use App\Enums\Sexo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ajustes que o revisor faz na hora de aprovar.
 *
 * Nao e a ficha inteira: e o punhado de campos que a proposta costuma nao
 * trazer. Quem precisa corrigir mais do que isso aprova e edita a ficha
 * depois, no modulo de Membros, que ja tem o formulario completo.
 */
class AprovarPreCadastroRequest extends FormRequest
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
            'sexo' => ['nullable', Rule::enum(Sexo::class)],
        ];
    }

    /**
     * Só os campos efetivamente informados viram ajuste.
     *
     * Sem isto, um `sexo` ausente no formulario chegaria como null e
     * sobrescreveria o que a proposta trazia.
     *
     * Isto e a primeira barreira, nao a unica: `AprovarPreCadastro::campos()`
     * (Task 8) filtra `$ajustes` de novo contra `camposDaProposta()` antes de
     * entrar no `fill()`/construtor do `Membro` — o service tem que ser
     * seguro para qualquer chamador, nao so para este controller.
     *
     * `congregacao_id` nao esta na lista: mudar a congregacao de uma ficha
     * existente e assunto do modulo de transferencias, nao de um ajuste na
     * hora de aprovar (mesma decisao documentada em
     * `AprovarPreCadastro::campos()`), e `Show.vue` nunca manda esse campo —
     * so existia aqui como validacao de um ajuste que nenhum formulario
     * envia.
     *
     * @return array<string, mixed>
     */
    public function ajustes(): array
    {
        return array_filter(
            $this->safe()->only(['sexo']),
            static fn (mixed $valor): bool => $valor !== null && $valor !== '',
        );
    }
}
