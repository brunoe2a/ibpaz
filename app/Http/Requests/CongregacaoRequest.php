<?php

namespace App\Http\Requests;

use App\Enums\TipoCongregacao;
use App\Models\Congregacao;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validacao de congregacao, usada tanto no cadastro quanto na edicao.
 *
 * Os dois fluxos tem exatamente as mesmas regras — a unica diferenca (a sede ja
 * existente pode ser ela mesma) e resolvida no `withValidator`.
 */
class CongregacaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permissao = $this->congregacaoEmEdicao() === null
            ? 'congregacoes.cadastrar'
            : 'congregacoes.editar';

        return $this->user()?->can($permissao) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:255'],
            'tipo' => ['required', Rule::enum(TipoCongregacao::class)],
            'endereco' => ['nullable', 'string', 'max:255'],
            'bairro' => ['nullable', 'string', 'max:255'],
            'cidade' => ['nullable', 'string', 'max:255'],
            'estado' => ['nullable', 'string', 'size:2'],
            'cep' => ['nullable', 'string', 'digits:8'],
            'telefone' => ['nullable', 'string', 'digits_between:10,11'],
            'email' => ['nullable', 'email', 'max:255'],
            'pastor_responsavel' => ['nullable', 'string', 'max:255'],
            'data_fundacao' => ['nullable', 'date', 'before_or_equal:today'],
            'ativa' => ['boolean'],
        ];
    }

    /**
     * So pode existir uma sede.
     *
     * Fica aqui (e nao num indice unico) porque MySQL nao suporta indice unico
     * parcial — "unico entre os registros com tipo = sede e sem soft delete".
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('tipo') !== TipoCongregacao::Sede->value) {
                return;
            }

            $emEdicao = $this->congregacaoEmEdicao();

            $jaExisteSede = Congregacao::query()
                ->where('tipo', TipoCongregacao::Sede)
                ->when($emEdicao !== null, fn ($query) => $query->whereKeyNot($emEdicao->getKey()))
                ->exists();

            if ($jaExisteSede) {
                $validator->errors()->add(
                    'tipo',
                    'Já existe uma sede cadastrada. A IBPaz tem uma única sede — as demais congregações são filiais.',
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nome' => 'nome',
            'tipo' => 'tipo',
            'cep' => 'CEP',
            'estado' => 'estado (UF)',
            'data_fundacao' => 'data de fundação',
            'pastor_responsavel' => 'pastor responsável',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cep.digits' => 'O CEP deve ter 8 dígitos.',
            'telefone.digits_between' => 'O telefone deve ter 10 ou 11 dígitos (com DDD).',
        ];
    }

    /**
     * Sanitiza mascaras antes de validar: o banco guarda so digitos.
     */
    protected function prepareForValidation(): void
    {
        $limpos = [];

        if ($this->has('cep')) {
            $limpos['cep'] = $this->somenteDigitos($this->input('cep'));
        }

        if ($this->has('telefone')) {
            $limpos['telefone'] = $this->somenteDigitos($this->input('telefone'));
        }

        if ($this->has('estado')) {
            $estado = $this->input('estado');
            $limpos['estado'] = is_string($estado) && trim($estado) !== ''
                ? mb_strtoupper(trim($estado))
                : null;
        }

        $this->merge($limpos);
    }

    private function somenteDigitos(mixed $valor): ?string
    {
        if (! is_string($valor)) {
            return null;
        }

        $digitos = preg_replace('/\D/', '', $valor) ?? '';

        return $digitos === '' ? null : $digitos;
    }

    private function congregacaoEmEdicao(): ?Congregacao
    {
        $congregacao = $this->route('congregacao');

        return $congregacao instanceof Congregacao ? $congregacao : null;
    }
}
