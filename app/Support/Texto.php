<?php

namespace App\Support;

use Transliterator;

/**
 * Utilitários de processamento de texto.
 */
class Texto
{
    /**
     * Remove acentos e diacríticos.
     *
     * Usa Transliterator (ICU intl) quando disponível; cai para iconv como fallback
     * se a extensão nao estiver disponível em produção.
     */
    public static function semAcento(string $texto): string
    {
        // ICU Transliterator: Any-Latin converte para latin sem acento, Latin-ASCII
        // remove o resto. Resultado: Várzea → Varzea, Código → Codigo, Endereço → Endereco.
        $transliterator = Transliterator::create('Any-Latin; Latin-ASCII');

        if ($transliterator !== null) {
            $resultado = $transliterator->transliterate($texto);

            return $resultado !== false ? $resultado : $texto;
        }

        // Fallback para iconv se intl nao estiver instalada (degradacao, nao erro fatal).
        $convertido = iconv('UTF-8', 'ASCII//TRANSLIT', $texto);

        return $convertido !== false ? $convertido : $texto;
    }
}
