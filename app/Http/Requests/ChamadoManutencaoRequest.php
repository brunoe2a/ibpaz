<?php

namespace App\Http\Requests;

use App\Enums\PrioridadeChamado;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChamadoManutencaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permissao = $this->route('chamado') === null
            ? 'manutencao.cadastrar'
            : 'manutencao.editar';

        return $this->user()?->can($permissao) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($this->user())],
            // O setor tem de ser da mesma congregação do chamado.
            'setor_id' => [
                'required', 'integer',
                new PertenceAMesmaCongregacao(
                    'setores',
                    $this->congregacaoAlvo(),
                    'O setor selecionado é de outra congregação.',
                ),
            ],
            // O bem tem de estar no setor escolhido.
            'bem_id' => ['nullable', 'integer', Rule::exists('bens', 'id')->where('setor_id', $this->integer('setor_id'))->whereNull('deleted_at')],
            'bem_em_manutencao' => ['boolean'],
            'titulo' => ['required', 'string', 'max:255'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'prioridade' => ['required', Rule::enum(PrioridadeChamado::class)],
            'responsavel_id' => ['nullable', 'integer', 'exists:users,id'],
            'data_abertura' => ['required', 'date', 'before_or_equal:today'],
            'data_prevista' => ['nullable', 'date', 'after_or_equal:data_abertura'],
            'fotos' => ['array', 'max:6'],
            'fotos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }

    private function congregacaoAlvo(): ?int
    {
        $valor = $this->input('congregacao_id');

        return $valor === null || $valor === '' ? null : (int) $valor;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'congregacao_id' => 'congregação',
            'setor_id' => 'setor',
            'data_abertura' => 'data de abertura',
            'data_prevista' => 'previsão',
            'responsavel_id' => 'responsável',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'data_abertura.before_or_equal' => 'A abertura não pode ser no futuro.',
            'data_prevista.after_or_equal' => 'A previsão não pode ser anterior à abertura.',
        ];
    }
}
