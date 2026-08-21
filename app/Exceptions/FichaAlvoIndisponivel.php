<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A proposta de atualizacao aponta para uma ficha que nao esta mais disponivel.
 *
 * Acontece quando o `Membro` foi apagado (soft delete) — ou deixou de existir
 * — entre o envio da proposta e a aprovacao: pelo CRUD interno, por uma fusao
 * de fichas, por qualquer caminho que nao passe pela aprovacao. A ficha
 * apagada ainda ocupa a linha (soft delete), entao o `find()` "sumir" seria
 * silencioso demais — melhor um erro tratavel, que o lote reporta, do que um
 * `ModelNotFoundException` cru estourando o processamento inteiro.
 */
class FichaAlvoIndisponivel extends RuntimeException
{
    public function __construct(
        public readonly int $propostaId,
        public readonly int $membroId,
    ) {
        parent::__construct(
            "A ficha #{$membroId} que a proposta #{$propostaId} deveria atualizar não está mais disponível."
        );
    }
}
