<?php

namespace App\Contracts;

use App\Services\Lembretes\Lembrete;

/**
 * Cada modulo que quer avisar alguem implementa isto e entra em
 * `DispararLembretes::FONTES`. Quem envia, quando e por onde fica no motor.
 */
interface FonteDeLembretes
{
    /** Chave em `ConfiguracaoDeComunicacao::TIPOS_DE_LEMBRETE`. */
    public function tipo(): string;

    /** @return iterable<Lembrete> */
    public function devidos(int $antecedenciaEmDias): iterable;
}
