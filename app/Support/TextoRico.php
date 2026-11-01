<?php

namespace App\Support;

use Mews\Purifier\Facades\Purifier;

/**
 * O que veio do editor vira HTML em e-mail e no portal. Por isso passa por aqui ao
 * gravar: a limitacao do editor nao vale contra requisicao forjada.
 */
final class TextoRico
{
    /** O editor vazio produz `<p><br></p>`, que precisa contar como vazio. */
    public static function limpar(?string $html): ?string
    {
        $limpo = trim(Purifier::clean((string) $html));

        return trim(strip_tags($limpo, '<img>')) === '' ? null : $limpo;
    }

    /** WhatsApp e texto puro: sem HTML para escapar. */
    public static function preencherSimples(string $texto, string $nome, ?string $congregacao): string
    {
        return strtr($texto, [
            '{nome}' => $nome,
            '{primeiro_nome}' => explode(' ', trim($nome))[0],
            '{congregacao}' => (string) $congregacao,
        ]);
    }

    /** Troca as variaveis com escape: nome de pessoa nao pode virar HTML. */
    public static function preencher(string $html, string $nome, ?string $congregacao): string
    {
        return strtr($html, [
            '{nome}' => e($nome),
            '{primeiro_nome}' => e(explode(' ', trim($nome))[0]),
            '{congregacao}' => e((string) $congregacao),
        ]);
    }
}
