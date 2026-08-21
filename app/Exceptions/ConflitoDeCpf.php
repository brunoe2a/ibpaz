<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Duas fichas disputando o mesmo CPF.
 *
 * Acontece em dois lugares: ao transformar candidato ao batismo em membro, e
 * ao aprovar um pre-cadastro. Nos dois casos a saida e a mesma — parar e
 * oferecer o vinculo com a ficha que ja existe, nunca criar a segunda.
 */
class ConflitoDeCpf extends RuntimeException
{
    public function __construct(
        public readonly string $cpf,
        public readonly int $membroExistenteId,
        public readonly string $membroExistenteNome,
    ) {
        parent::__construct(
            "O CPF {$cpf} já pertence à ficha de {$membroExistenteNome} (#{$membroExistenteId})."
        );
    }
}
