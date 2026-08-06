<?php

namespace App\Rules;

use App\Models\Congregacao;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A congregação informada está dentro do alcance deste usuário?
 *
 * `exists:congregacoes,id` só prova que a congregação existe — não que quem
 * está enviando o formulário pode escrever nela. Sem esta regra, um usuário
 * preso à Filial A cria membros, departamentos e chamados na Filial B só
 * trocando o id no corpo da requisição: a tela esconde a opção, mas a tela não
 * é a autorização.
 *
 * Administradores e pastores (`veTodasCongregacoes()`) passam por qualquer
 * congregação existente.
 */
class CongregacaoPermitida implements ValidationRule
{
    public function __construct(private readonly ?User $usuario) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if ($this->usuario === null) {
            $fail('Não foi possível identificar o usuário.');

            return;
        }

        if (! Congregacao::query()->whereKey($value)->exists()) {
            $fail('A congregação selecionada não existe.');

            return;
        }

        if ($this->usuario->veTodasCongregacoes()) {
            return;
        }

        if ((int) $value !== (int) $this->usuario->congregacao_id) {
            $fail('Você só pode registrar dados na sua própria congregação.');
        }
    }
}
