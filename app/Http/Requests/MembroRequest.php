<?php

namespace App\Http\Requests;

use App\Enums\CargoEclesiastico;
use App\Enums\Escolaridade;
use App\Enums\EstadoCivil;
use App\Enums\FormaEntrada;
use App\Enums\Sexo;
use App\Http\Requests\Concerns\SanitizaCamposDeFicha;
use App\Models\Membro;
use App\Rules\CongregacaoPermitida;
use App\Rules\CpfValido;
use App\Rules\PertenceAMesmaCongregacao;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ficha de membro — cadastro e edicao.
 *
 * **Minimizacao LGPD:** so `nome` e `congregacao_id` sao obrigatorios.
 * A ficha e longa e pode ser completada aos poucos; ninguem e obrigado a
 * declarar religiao do conjuge ou filiacao para ser cadastrado.
 */
class MembroRequest extends FormRequest
{
    use SanitizaCamposDeFicha;

    public function authorize(): bool
    {
        $permissao = $this->membroEmEdicao() === null
            ? 'membros.cadastrar'
            : 'membros.editar';

        return $this->user()?->can($permissao) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Identificacao
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($this->user())],
            'forma_entrada' => ['required', Rule::enum(FormaEntrada::class)],
            'visitante_id' => ['nullable', 'integer'],
            'data_recebimento' => ['nullable', 'date'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remover_foto' => ['boolean'],

            // Dados pessoais
            'nome' => ['required', 'string', 'max:255'],
            'cpf' => [
                'nullable', 'string', 'digits:11', new CpfValido,
                Rule::unique('membros', 'cpf')->ignore($this->membroEmEdicao()?->getKey()),
            ],
            'cargo' => ['nullable', Rule::enum(CargoEclesiastico::class)],
            'sexo' => ['nullable', Rule::enum(Sexo::class)],
            'estado_civil' => ['nullable', Rule::enum(EstadoCivil::class)],
            'data_nascimento' => ['nullable', 'date', 'before_or_equal:today'],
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

            // Dados profissionais
            'ocupacao_principal' => ['nullable', 'string', 'max:255'],
            'empresa' => ['nullable', 'string', 'max:255'],
            'telefone_empresa' => ['nullable', 'string', 'digits_between:10,11'],
            'endereco_empresa' => ['nullable', 'string', 'max:255'],
            'escolaridade' => ['nullable', Rule::enum(Escolaridade::class)],
            'curso_formacao' => ['nullable', 'string', 'max:255'],

            // Batismo
            'batismo_data' => ['nullable', 'date', 'before_or_equal:today'],
            'batismo_igreja' => ['nullable', 'string', 'max:255'],
            'batismo_cidade' => ['nullable', 'string', 'max:255'],
            'batismo_estado' => ['nullable', 'string', 'size:2'],

            // Igreja anterior — obrigatoria quando a entrada e por transferencia
            'igreja_anterior_nome' => [
                Rule::requiredIf(fn (): bool => $this->input('forma_entrada') === FormaEntrada::Transferencia->value),
                'nullable', 'string', 'max:255',
            ],
            'igreja_anterior_cidade' => [
                Rule::requiredIf(fn (): bool => $this->input('forma_entrada') === FormaEntrada::Transferencia->value),
                'nullable', 'string', 'max:255',
            ],
            'igreja_anterior_estado' => [
                Rule::requiredIf(fn (): bool => $this->input('forma_entrada') === FormaEntrada::Transferencia->value),
                'nullable', 'string', 'size:2',
            ],

            // Preferencias e talentos
            'preferencia_esporte' => ['nullable', 'string', 'max:255'],
            'preferencia_comida' => ['nullable', 'string', 'max:255'],
            'preferencia_leitura' => ['nullable', 'string', 'max:255'],
            'talentos' => ['nullable', 'string', 'max:2000'],

            // Familia
            'conjuge_nome' => ['nullable', 'string', 'max:255'],
            // Conjuge que tambem e membro da igreja: vira vinculo, nao texto.
            'conjuge_membro_id' => [
                'nullable', 'integer',
                // Ninguem e conjuge de si mesmo — e um clique fácil de dar
                // numa lista onde o proprio nome aparece.
                Rule::notIn(array_filter([$this->membroEmEdicao()?->getKey()])),
                new PertenceAMesmaCongregacao(
                    'membros',
                    $this->congregacaoAlvo(),
                    'O cônjuge selecionado é membro de outra congregação.',
                ),
            ],
            'conjuge_nao_membro' => ['boolean'],
            'conjuge_escolaridade' => ['nullable', Rule::enum(Escolaridade::class)],
            'conjuge_profissao' => ['nullable', 'string', 'max:255'],
            'conjuge_religiao' => ['nullable', 'string', 'max:255'],
            'data_casamento' => ['nullable', 'date', 'before_or_equal:today'],
            'filhos' => ['array', 'max:20'],
            'filhos.*.nome' => ['required', 'string', 'max:255'],
            'filhos.*.data_nascimento' => ['nullable', 'date', 'before_or_equal:today'],
            'filhos.*.filho_membro_id' => [
                'nullable', 'integer',
                new PertenceAMesmaCongregacao(
                    'membros',
                    $this->congregacaoAlvo(),
                    'O filho selecionado é membro de outra congregação.',
                ),
            ],
            // Filho maior: dados básicos da ficha que nasce ao salvar.
            'filhos.*.cadastro' => ['nullable', 'array'],
            'filhos.*.cadastro.sexo' => ['nullable', Rule::enum(Sexo::class)],
            'filhos.*.cadastro.celular' => ['nullable', 'string', 'max:20'],
            'filhos.*.cadastro.email' => ['nullable', 'email', 'max:255'],

            // Vida na igreja
            'pertence_pg' => ['boolean'],
            'pg_qual' => ['nullable', 'string', 'max:255'],
            'motivo_escolha_ibpaz' => ['nullable', 'string', 'max:2000'],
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
            'forma_entrada' => 'forma de entrada',
            'data_recebimento' => 'data de recebimento',
            'nome' => 'nome',
            'cpf' => 'CPF',
            'cargo' => 'cargo',
            'sexo' => 'sexo',
            'estado_civil' => 'estado civil',
            'data_nascimento' => 'data de nascimento',
            'natural_de' => 'natural de',
            'nome_pai' => 'nome do pai',
            'nome_mae' => 'nome da mãe',
            'cep' => 'CEP',
            'telefone_residencial' => 'telefone residencial',
            'celular' => 'celular',
            'ocupacao_principal' => 'ocupação principal',
            'telefone_empresa' => 'telefone da empresa',
            'endereco_empresa' => 'endereço da empresa',
            'curso_formacao' => 'curso de formação',
            'batismo_data' => 'data do batismo',
            'batismo_igreja' => 'igreja do batismo',
            'igreja_anterior_nome' => 'nome da igreja anterior',
            'igreja_anterior_cidade' => 'cidade da igreja anterior',
            'igreja_anterior_estado' => 'estado da igreja anterior',
            'conjuge_nome' => 'nome do cônjuge',
            'conjuge_membro_id' => 'cônjuge',
            'data_casamento' => 'data do casamento',
            'pg_qual' => 'qual PG',
            'motivo_escolha_ibpaz' => 'motivo da escolha da IBPaz',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cpf.digits' => 'O CPF deve ter 11 dígitos.',
            'cpf.unique' => 'Já existe uma ficha com este CPF.',
            'estado.size' => 'A UF deve ter 2 letras.',
            'cep.digits' => 'O CEP deve ter 8 dígitos.',
            'telefone_residencial.digits_between' => 'O telefone deve ter 10 ou 11 dígitos (com DDD).',
            'celular.digits_between' => 'O celular deve ter 10 ou 11 dígitos (com DDD).',
            'telefone_empresa.digits_between' => 'O telefone deve ter 10 ou 11 dígitos (com DDD).',
            'igreja_anterior_nome.required' => 'Informe a igreja anterior — a entrada por transferência exige esse dado.',
            'igreja_anterior_cidade.required' => 'Informe a cidade da igreja anterior.',
            'igreja_anterior_estado.required' => 'Informe o estado da igreja anterior.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->sanitizarFicha(
            camposDigitos: ['cpf', 'cep', 'telefone_residencial', 'celular', 'telefone_empresa'],
            camposUf: ['estado', 'batismo_estado', 'igreja_anterior_estado'],
        );

        // O bloco "Família" só vale para casados, igual à ficha física. Os
        // campos de cônjuge são zerados aqui (antes de validar) em vez de
        // recusados: quem marcou "casado" por engano e voltou atrás não deve
        // precisar limpar campo por campo para conseguir salvar. Os filhos
        // ficam — mãe solteira também tem filhos, e apagá-los seria perda de
        // dado real por causa de um campo de estado civil.
        if ($this->input('estado_civil') !== EstadoCivil::Casado->value) {
            $this->merge([
                'conjuge_nome' => null,
                'conjuge_membro_id' => null,
                'conjuge_escolaridade' => null,
                'conjuge_profissao' => null,
                'conjuge_religiao' => null,
                'data_casamento' => null,
            ]);
        }
    }

    /**
     * Congregacao que o formulario esta mirando — usada pelas regras de
     * consistencia entre entidades.
     */
    private function congregacaoAlvo(): ?int
    {
        $valor = $this->input('congregacao_id');

        return $valor === null || $valor === '' ? null : (int) $valor;
    }

    private function membroEmEdicao(): ?Membro
    {
        $membro = $this->route('membro');

        return $membro instanceof Membro ? $membro : null;
    }
}
