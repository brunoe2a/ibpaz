<?php

namespace App\Http\Requests;

use App\Enums\Escolaridade;
use App\Enums\EstadoCivil;
use App\Enums\Sexo;
use App\Enums\StatusCandidato;
use App\Http\Requests\Concerns\SanitizaCamposDeFicha;
use App\Models\CandidatoBatismo;
use App\Rules\CongregacaoPermitida;
use App\Rules\CpfValido;
use App\Rules\PertenceAMesmaCongregacao;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ficha de batismo — cadastro e edicao do candidato.
 *
 * Mesma minimizacao da ficha de membro: so `nome`, `sexo` e `congregacao_id`
 * sao obrigatorios.
 */
class CandidatoBatismoRequest extends FormRequest
{
    use SanitizaCamposDeFicha;

    public function authorize(): bool
    {
        $permissao = $this->route('candidato') === null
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
            // A turma tem de ser da mesma congregação do candidato.
            'turma_batismo_id' => [
                'nullable', 'integer',
                new PertenceAMesmaCongregacao(
                    'turmas_batismo',
                    $this->congregacaoAlvo(),
                    'A turma selecionada é de outra congregação.',
                ),
            ],
            'status' => ['nullable', Rule::enum(StatusCandidato::class)],

            // Membro ja cadastrado que vai se batizar: a ficha nao e digitada
            // de novo, e ligada. `Rule::unique` impede duas candidaturas vivas
            // da mesma pessoa — o registro de quem ja foi batizado antes fica,
            // porque tem soft delete e sai da checagem.
            'visitante_id' => [
                'nullable',
                'integer',
                new PertenceAMesmaCongregacao('visitantes', $this->integer('congregacao_id')),
            ],
            'membro_id' => [
                'nullable', 'integer',
                new PertenceAMesmaCongregacao(
                    'membros',
                    $this->congregacaoAlvo(),
                    'O membro selecionado é de outra congregação.',
                ),
                Rule::unique('candidatos_batismo', 'membro_id')
                    ->whereNull('deleted_at')
                    ->ignore($this->candidato()?->getKey()),
            ],

            'nome' => ['required', 'string', 'max:255'],
            // Sem `Rule::unique` aqui: a mesma pessoa pode ter ficha de membro
            // e ficha de candidato com o mesmo CPF (ver migration).
            'cpf' => ['nullable', 'string', 'digits:11', new CpfValido],
            'sexo' => ['required', Rule::enum(Sexo::class)],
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

            'ocupacao_principal' => ['nullable', 'string', 'max:255'],
            'empresa' => ['nullable', 'string', 'max:255'],
            'telefone_empresa' => ['nullable', 'string', 'digits_between:10,11'],
            'endereco_empresa' => ['nullable', 'string', 'max:255'],
            'escolaridade' => ['nullable', Rule::enum(Escolaridade::class)],
            'curso_formacao' => ['nullable', 'string', 'max:255'],

            'talentos' => ['nullable', 'string', 'max:2000'],

            'conjuge_nome' => ['nullable', 'string', 'max:255'],
            'conjuge_membro_id' => [
                'nullable', 'integer',
                new PertenceAMesmaCongregacao(
                    'membros',
                    $this->congregacaoAlvo(),
                    'O cônjuge selecionado é membro de outra congregação.',
                ),
            ],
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
            'deseja_ser_membro' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'congregacao_id' => 'congregação',
            'turma_batismo_id' => 'turma',
            'nome' => 'nome',
            'cpf' => 'CPF',
            'sexo' => 'sexo',
            'cidade' => 'cidade',
            'estado' => 'estado',
            'cep' => 'CEP',
            'deseja_ser_membro' => 'desejo de se tornar membro',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cpf.digits' => 'O CPF deve ter 11 dígitos.',
            'estado.size' => 'A UF deve ter 2 letras.',
            'cep.digits' => 'O CEP deve ter 8 dígitos.',
            'celular.digits_between' => 'O celular deve ter 10 ou 11 dígitos (com DDD).',
            'telefone_residencial.digits_between' => 'O telefone deve ter 10 ou 11 dígitos (com DDD).',
            'telefone_empresa.digits_between' => 'O telefone deve ter 10 ou 11 dígitos (com DDD).',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->sanitizarFicha(
            camposDigitos: ['cpf', 'cep', 'telefone_residencial', 'celular', 'telefone_empresa'],
            camposUf: ['estado'],
        );

        // Mesma regra da ficha de membro: bloco Família só vale para casados.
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

    private function congregacaoAlvo(): ?int
    {
        $valor = $this->input('congregacao_id');

        return $valor === null || $valor === '' ? null : (int) $valor;
    }

    /** Candidato em edição, quando houver. */
    public function candidato(): ?CandidatoBatismo
    {
        $candidato = $this->route('candidato');

        return $candidato instanceof CandidatoBatismo ? $candidato : null;
    }
}
