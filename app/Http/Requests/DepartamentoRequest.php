<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DepartamentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permissao = $this->route('departamento') === null
            ? 'departamentos.cadastrar'
            : 'departamentos.editar';

        return $this->user()?->can($permissao) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'congregacao_id' => ['required', 'integer', 'exists:congregacoes,id'],
            'nome' => ['required', 'string', 'max:255'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'ativo' => ['boolean'],
            // Lideranças: membro cadastrado OU nome livre, nunca os dois vazios.
            'lideres' => ['array', 'max:10'],
            'lideres.*.membro_id' => ['nullable', 'integer', 'exists:membros,id'],
            'lideres.*.lider_nome_livre' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['congregacao_id' => 'congregação'];
    }

    /**
     * @return array<int, array{membro_id: int|null, lider_nome_livre: string|null}>
     */
    public function lideres(): array
    {
        $lideres = [];

        foreach ($this->input('lideres', []) as $lider) {
            $membroId = $lider['membro_id'] ?? null;
            $nomeLivre = trim((string) ($lider['lider_nome_livre'] ?? ''));

            // Linha em branco no repeater não vira liderança fantasma.
            if ($membroId === null && $nomeLivre === '') {
                continue;
            }

            $lideres[] = [
                'membro_id' => $membroId === null ? null : (int) $membroId,
                'lider_nome_livre' => $nomeLivre === '' ? null : $nomeLivre,
            ];
        }

        return $lideres;
    }
}
