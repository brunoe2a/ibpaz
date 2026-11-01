<?php

namespace App\Http\Requests;

use App\Enums\TipoProgramacao;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProgramacaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permissao = $this->route('programacao') === null
            ? 'calendario.cadastrar'
            : 'calendario.editar';

        return $this->user()?->can($permissao) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $congregacao = $this->congregacaoAlvo();

        return [
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($this->user())],
            'titulo' => ['required', 'string', 'max:255'],
            'tipo' => ['required', Rule::enum(TipoProgramacao::class)],
            'data_programacao' => ['required', 'date'],
            'data_fim' => ['nullable', 'date', 'after_or_equal:data_programacao'],
            'hora_inicio' => ['nullable', 'date_format:H:i'],
            'hora_fim' => ['nullable', 'date_format:H:i', 'after:hora_inicio'],
            'local' => ['nullable', 'string', 'max:255'],
            'departamento_id' => [
                'nullable', 'integer',
                new PertenceAMesmaCongregacao(
                    'departamentos',
                    $congregacao,
                    'O departamento selecionado é de outra congregação.',
                ),
            ],
            'evento_id' => [
                'nullable', 'integer',
                new PertenceAMesmaCongregacao(
                    'eventos',
                    $congregacao,
                    'O evento selecionado é de outra congregação.',
                ),
            ],
            'setor_id' => [
                'nullable', 'integer',
                new PertenceAMesmaCongregacao('setores', $congregacao, 'O setor selecionado é de outra congregação.'),
            ],
            'visibilidade' => ['nullable', Rule::in(['publica', 'lideranca', 'interna'])],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'cor' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
    }

    /**
     * Dados prontos para o model — `data_programacao` volta a ser `data_inicio`.
     *
     * O campo viaja renomeado porque `data` e derivados chocam com nomes
     * reservados do `useForm` do Inertia v3.
     *
     * @return array<string, mixed>
     */
    public function dadosDaProgramacao(): array
    {
        $dados = $this->safe()->except(['data_programacao']);
        $dados['data_inicio'] = $this->validated('data_programacao');

        return $dados;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'congregacao_id' => 'congregação',
            'data_programacao' => 'data',
            'data_fim' => 'data de término',
            'hora_inicio' => 'hora de início',
            'hora_fim' => 'hora de término',
            'departamento_id' => 'departamento',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cor.regex' => 'A cor deve estar no formato #RRGGBB.',
            'hora_fim.after' => 'O término precisa ser depois do início.',
        ];
    }

    private function congregacaoAlvo(): ?int
    {
        $valor = $this->input('congregacao_id');

        return $valor === null || $valor === '' ? null : (int) $valor;
    }
}
