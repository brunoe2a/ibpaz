<?php

namespace App\Http\Requests\Concerns;

/**
 * Limpeza dos campos que chegam mascarados da tela.
 *
 * O banco guarda **so digitos** em CEP e telefone, e UF sempre em caixa alta.
 * Fazer isso no Form Request (e nao no controller) garante que a validacao
 * enxergue o mesmo valor que sera gravado — validar "(65) 99999-8888" com
 * `digits_between` daria falso negativo.
 */
trait SanitizaCamposDeFicha
{
    /**
     * @param  list<string>  $camposDigitos
     * @param  list<string>  $camposUf
     */
    protected function sanitizarFicha(array $camposDigitos = [], array $camposUf = []): void
    {
        $limpos = [];

        foreach ($camposDigitos as $campo) {
            if ($this->has($campo)) {
                $limpos[$campo] = $this->somenteDigitos($this->input($campo));
            }
        }

        foreach ($camposUf as $campo) {
            if (! $this->has($campo)) {
                continue;
            }

            $valor = $this->input($campo);
            $limpos[$campo] = is_string($valor) && trim($valor) !== ''
                ? mb_strtoupper(trim($valor))
                : null;
        }

        $this->merge($limpos);
    }

    protected function somenteDigitos(mixed $valor): ?string
    {
        if (! is_string($valor)) {
            return null;
        }

        $digitos = preg_replace('/\D/', '', $valor) ?? '';

        return $digitos === '' ? null : $digitos;
    }
}
