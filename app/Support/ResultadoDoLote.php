<?php

namespace App\Support;

/**
 * O que aconteceu numa aprovacao em lote.
 *
 * Os conflitos sao **reportados**, nunca silenciados: aprovar 48 de 50 e dizer
 * "50 aprovados" e como perder duas fichas sem avisar ninguem.
 */
class ResultadoDoLote
{
    public int $aprovados = 0;

    /** @var list<array{id: int, nome: string, motivo: string}> */
    public array $conflitos = [];

    public function conflito(int $id, string $nome, string $motivo): void
    {
        $this->conflitos[] = ['id' => $id, 'nome' => $nome, 'motivo' => $motivo];
    }
}
