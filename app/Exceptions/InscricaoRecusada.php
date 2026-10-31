<?php

namespace App\Exceptions;

use App\Models\EventoInscricao;
use RuntimeException;

/** A mensagem é mostrada à pessoa que está se inscrevendo. */
class InscricaoRecusada extends RuntimeException
{
    public function __construct(
        string $mensagem,
        public readonly ?EventoInscricao $existente = null,
    ) {
        parent::__construct($mensagem);
    }
}
