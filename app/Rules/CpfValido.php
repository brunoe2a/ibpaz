<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida CPF pelo digito verificador.
 *
 * Existe como regra **e** como metodo estatico: a validacao de formulario usa
 * a regra, e a importacao das fichas antigas usa o `passa()` direto, sem
 * montar um validator inteiro para cada uma das 740 linhas.
 *
 * Recebe **somente digitos**. Tirar mascara e trabalho de quem chama —
 * no formulario e o `prepareForValidation`, na importacao e o normalizador.
 */
class CpfValido implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::passa($value)) {
            $fail('O CPF informado não é válido.');
        }
    }

    public static function passa(string $digitos): bool
    {
        if (strlen($digitos) !== 11 || preg_match('/\D/', $digitos) === 1) {
            return false;
        }

        // 000.000.000-00, 111.111.111-11 e companhia passam na conta mas nao
        // sao CPF de ninguem — sao o que se digita para "preencher o campo".
        if (preg_match('/^(\d)\1{10}$/', $digitos) === 1) {
            return false;
        }

        foreach ([9, 10] as $posicao) {
            $soma = 0;

            for ($i = 0; $i < $posicao; $i++) {
                $soma += (int) $digitos[$i] * (($posicao + 1) - $i);
            }

            $esperado = ((10 * $soma) % 11) % 10;

            if ((int) $digitos[$posicao] !== $esperado) {
                return false;
            }
        }

        return true;
    }
}
