<?php

namespace App\Support;

/**
 * Nome reduzido para a vitrine publica do site: primeiro e ultimo nome.
 * Nome completo de membro nao precisa ir para a internet.
 */
class NomeCurto
{
    /** Particulas que nao contam como sobrenome quando sobram no fim. */
    private const PARTICULAS = ['da', 'de', 'do', 'das', 'dos', 'e'];

    public static function de(string $nome): string
    {
        $palavras = preg_split('/\s+/u', trim($nome), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        while (count($palavras) > 1 && in_array(mb_strtolower((string) end($palavras)), self::PARTICULAS, true)) {
            array_pop($palavras);
        }

        if (count($palavras) <= 1) {
            return $palavras[0] ?? '';
        }

        return $palavras[0].' '.end($palavras);
    }
}
