<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * O registro relacionado é da mesma congregação do registro que o recebe?
 *
 * `exists:membros,id` prova que o membro existe, não que ele é *desta* igreja.
 * Sem esta regra, dá para pendurar um membro da Filial B num departamento da
 * Filial A, ou apontar um chamado da sede para um setor de outra congregação —
 * misturando dados de congregações que o sistema promete manter separadas.
 */
class PertenceAMesmaCongregacao implements ValidationRule
{
    /**
     * @param  string  $tabela  tabela do registro relacionado (ex.: `membros`)
     * @param  int|null  $congregacaoId  congregação esperada
     * @param  string  $mensagem  o que dizer quando não bate
     */
    public function __construct(
        private readonly string $tabela,
        private readonly ?int $congregacaoId,
        private readonly string $mensagem = 'O registro selecionado é de outra congregação.',
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if ($this->congregacaoId === null) {
            $fail('Selecione a congregação antes.');

            return;
        }

        $congregacaoDoRegistro = DB::table($this->tabela)
            ->where('id', $value)
            ->value('congregacao_id');

        if ($congregacaoDoRegistro === null) {
            $fail('O registro selecionado não existe.');

            return;
        }

        if ((int) $congregacaoDoRegistro !== $this->congregacaoId) {
            $fail($this->mensagem);
        }
    }
}
