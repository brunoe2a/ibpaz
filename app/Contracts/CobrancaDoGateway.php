<?php

namespace App\Contracts;

/** O que o Mercado Pago precisa saber de uma cobranca, seja de evento ou de contribuicao. */
interface CobrancaDoGateway
{
    public function referenciaExterna(): string;

    public function valorDaCobranca(): string;

    /** Fixa por cobranca: repetir a chamada nao cria outra ordem. */
    public function chaveDeIdempotencia(): string;
}
