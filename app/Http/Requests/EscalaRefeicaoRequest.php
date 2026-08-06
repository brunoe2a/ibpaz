<?php

namespace App\Http\Requests;

use App\Enums\StatusEscala;
use App\Enums\TurnoRefeicao;
use App\Models\EscalaRefeicao;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class EscalaRefeicaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permissao = $this->escalaEmEdicao() === null
            ? 'cozinha.cadastrar'
            : 'cozinha.editar';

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
            // `data` e nome reservado no useForm do Inertia v3 — o campo viaja
            // como `data_escala` e vira `data` no controller.
            'data_escala' => ['required', 'date'],
            'turno' => ['required', Rule::enum(TurnoRefeicao::class)],
            'departamento_id' => [
                'nullable', 'integer',
                new PertenceAMesmaCongregacao(
                    'departamentos',
                    $congregacao,
                    'O departamento selecionado é de outra congregação.',
                ),
            ],
            'membro_responsavel_id' => [
                'nullable', 'integer',
                new PertenceAMesmaCongregacao(
                    'membros',
                    $congregacao,
                    'O responsável selecionado é de outra congregação.',
                ),
            ],
            'cardapio' => ['nullable', 'string', 'max:2000'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::enum(StatusEscala::class)],
            'equipe' => ['array', 'max:40'],
            'equipe.*.membro_id' => [
                'required', 'integer',
                new PertenceAMesmaCongregacao(
                    'membros',
                    $congregacao,
                    'Há alguém da equipe que é membro de outra congregação.',
                ),
            ],
            'equipe.*.funcao' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->recusarDuplicidade($validator);
            $this->recusarRealizadaNoFuturo($validator);
        });
    }

    /**
     * Não pode haver duas escalas para a mesma congregação, data e turno.
     *
     * A unique do banco já garante isso, mas explodir com erro de integridade na
     * cara da secretaria não é resposta — aqui vira mensagem de campo.
     */
    private function recusarDuplicidade(Validator $validator): void
    {
        $emEdicao = $this->escalaEmEdicao();

        $existe = EscalaRefeicao::query()
            ->where('congregacao_id', $this->input('congregacao_id'))
            ->whereDate('data', $this->input('data_escala'))
            ->where('turno', $this->input('turno'))
            ->when($emEdicao !== null, fn ($q) => $q->whereKeyNot($emEdicao->getKey()))
            ->exists();

        if ($existe) {
            $validator->errors()->add(
                'turno',
                'Já existe uma escala para esta congregação nesta data e turno.',
            );
        }
    }

    /**
     * "Realizada" é um fato, não um plano: só a partir da data.
     */
    private function recusarRealizadaNoFuturo(Validator $validator): void
    {
        if ($this->input('status') !== StatusEscala::Realizada->value) {
            return;
        }

        $data = $this->input('data_escala');

        if (! is_string($data) || $data === '') {
            return;
        }

        if (Carbon::parse($data)->startOfDay()->isFuture()) {
            $validator->errors()->add(
                'status',
                'Só é possível marcar como realizada a partir da data da escala.',
            );
        }
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'congregacao_id' => 'congregação',
            'departamento_id' => 'departamento responsável',
            'membro_responsavel_id' => 'membro responsável',
            'cardapio' => 'cardápio',
            'data_escala' => 'data',
        ];
    }

    /**
     * Dados prontos para o model — `data_escala` volta a ser `data`.
     *
     * @return array<string, mixed>
     */
    public function dadosDaEscala(): array
    {
        $dados = $this->safe()->except(['equipe', 'data_escala']);
        $dados['data'] = $this->validated('data_escala');

        return $dados;
    }

    private function congregacaoAlvo(): ?int
    {
        $valor = $this->input('congregacao_id');

        return $valor === null || $valor === '' ? null : (int) $valor;
    }

    public function escalaEmEdicao(): ?EscalaRefeicao
    {
        $escala = $this->route('escala');

        return $escala instanceof EscalaRefeicao ? $escala : null;
    }
}
