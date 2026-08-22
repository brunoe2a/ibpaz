<?php

namespace App\Http\Requests;

use App\Enums\Escolaridade;
use App\Enums\EstadoCivil;
use App\Enums\Sexo;
use App\Http\Requests\Concerns\SanitizaCamposDeFicha;
use App\Support\IdentidadePublica;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * A ficha enviada pelo link publico.
 *
 * Espelha o `MembroRequest`, com cinco diferencas deliberadas:
 *
 * - **nao aceita `cpf`** — ele vem da sessao, nunca do formulario (ver
 *   `PreCadastroPublicoController::enviar`);
 * - **nao aceita `conjuge_membro_id`** — escolher conjuge numa lista exigiria
 *   expor a lista de membros numa tela publica;
 * - **nao aceita `cargo`** — cargo eclesiastico e atribuido pela lideranca,
 *   nunca autodeclarado; um visitante identificado como membro que reenvia a
 *   ficha nao apaga o proprio cargo por isto ficar de fora, porque
 *   `AprovarPreCadastro::campos()` nao sobrescreve com valor nulo;
 * - **exige `consentimento`** — base legal do tratamento (LGPD);
 * - **exige `data_nascimento`** (nullable no `MembroRequest`) — uma proposta
 *   sem essa data nunca poderia ser reconfirmada por `identificar()`
 *   (Task 12), que casa CPF **e** data de nascimento.
 *
 * `sexo` e opcional, como na ficha de membro desde a migration de 2026-08-20.
 */
class PreCadastroPublicoRequest extends FormRequest
{
    use SanitizaCamposDeFicha;

    public function authorize(): bool
    {
        // Quem passou pela identificacao pode enviar. O `enviar()` confere a
        // sessao de novo antes de gravar — aqui e so o portao.
        return IdentidadePublica::daSessao($this) !== null;
    }

    /**
     * Sem sessao valida, redireciona para o inicio em vez do 403 padrao do
     * Laravel — o mesmo desfecho que `PreCadastroPublicoController::ficha()`
     * ja da para quem chega sem identificacao, e o que o formulario publico
     * espera ao ser reenviado depois da sessao expirar. Tambem evita rodar
     * `rules()` sobre o payload de quem nem passou pelo portao.
     */
    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(redirect()->route('pre-cadastro.inicio'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'congregacao_id' => ['required', 'integer', 'exists:congregacoes,id'],
            'consentimento' => ['accepted'],

            'nome' => ['required', 'string', 'max:255'],
            'sexo' => ['nullable', Rule::enum(Sexo::class)],
            'estado_civil' => ['nullable', Rule::enum(EstadoCivil::class)],
            // Obrigatoria (ao contrario do `MembroRequest`): uma proposta
            // gravada sem data de nascimento nunca poderia ser reconfirmada
            // por `identificar()` (Task 12), que compara essa data — a pessoa
            // ficaria permanentemente incapaz de se autoidentificar de novo.
            'data_nascimento' => ['required', 'date', 'before_or_equal:today'],
            'natural_de' => ['nullable', 'string', 'max:255'],
            'nome_pai' => ['nullable', 'string', 'max:255'],
            'nome_mae' => ['nullable', 'string', 'max:255'],
            'endereco' => ['nullable', 'string', 'max:255'],
            'bairro' => ['nullable', 'string', 'max:255'],
            'cidade' => ['nullable', 'string', 'max:255'],
            'estado' => ['nullable', 'string', 'size:2'],
            'cep' => ['nullable', 'string', 'digits:8'],
            'telefone_residencial' => ['nullable', 'string', 'digits_between:10,11'],
            'celular' => ['nullable', 'string', 'digits_between:10,11'],
            'email' => ['nullable', 'email', 'max:255'],

            'ocupacao_principal' => ['nullable', 'string', 'max:255'],
            'empresa' => ['nullable', 'string', 'max:255'],
            'telefone_empresa' => ['nullable', 'string', 'digits_between:10,11'],
            'endereco_empresa' => ['nullable', 'string', 'max:255'],
            'escolaridade' => ['nullable', Rule::enum(Escolaridade::class)],
            'curso_formacao' => ['nullable', 'string', 'max:255'],

            'batismo_data' => ['nullable', 'date', 'before_or_equal:today'],
            'batismo_igreja' => ['nullable', 'string', 'max:255'],
            'batismo_cidade' => ['nullable', 'string', 'max:255'],
            'batismo_estado' => ['nullable', 'string', 'size:2'],

            'igreja_anterior_nome' => ['nullable', 'string', 'max:255'],
            'igreja_anterior_cidade' => ['nullable', 'string', 'max:255'],
            'igreja_anterior_estado' => ['nullable', 'string', 'size:2'],

            'preferencia_esporte' => ['nullable', 'string', 'max:255'],
            'preferencia_comida' => ['nullable', 'string', 'max:255'],
            'preferencia_leitura' => ['nullable', 'string', 'max:255'],
            'talentos' => ['nullable', 'string', 'max:2000'],

            'conjuge_nome' => ['nullable', 'string', 'max:255'],
            'conjuge_escolaridade' => ['nullable', Rule::enum(Escolaridade::class)],
            'conjuge_profissao' => ['nullable', 'string', 'max:255'],
            'conjuge_religiao' => ['nullable', 'string', 'max:255'],
            'data_casamento' => ['nullable', 'date', 'before_or_equal:today'],

            'filhos' => ['array', 'max:20'],
            'filhos.*.nome' => ['required', 'string', 'max:255'],
            'filhos.*.data_nascimento' => ['nullable', 'date', 'before_or_equal:today'],

            'pertence_pg' => ['boolean'],
            'pg_qual' => ['nullable', 'string', 'max:255'],
            'motivo_escolha_ibpaz' => ['nullable', 'string', 'max:2000'],

            // 4 MB. A primeira barreira, nao a que protege — o que protege e a
            // re-encodificacao no `FotoDePreCadastro`.
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'congregacao_id' => 'congregação',
            'nome' => 'nome',
            'data_nascimento' => 'data de nascimento',
            'cep' => 'CEP',
            'consentimento' => 'consentimento',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'consentimento.accepted' => 'É preciso concordar com o uso dos dados para enviar a ficha.',
            'cep.digits' => 'O CEP deve ter 8 dígitos.',
            'celular.digits_between' => 'O celular deve ter 10 ou 11 dígitos (com DDD).',
            'telefone_residencial.digits_between' => 'O telefone deve ter 10 ou 11 dígitos (com DDD).',
            'foto.max' => 'A foto precisa ter no máximo 4 MB.',
            'foto.mimes' => 'Envie a foto em JPG, PNG ou WEBP.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->sanitizarFicha(
            camposDigitos: ['cep', 'telefone_residencial', 'celular', 'telefone_empresa'],
            camposUf: ['estado', 'batismo_estado', 'igreja_anterior_estado'],
        );

        // Mesmo criterio do `MembroRequest`: o bloco de conjuge so vale para
        // casados. Os filhos ficam — mae solteira tambem tem filhos.
        if ($this->input('estado_civil') !== EstadoCivil::Casado->value) {
            $this->merge([
                'conjuge_nome' => null,
                'conjuge_escolaridade' => null,
                'conjuge_profissao' => null,
                'conjuge_religiao' => null,
                'data_casamento' => null,
            ]);
        }
    }
}
