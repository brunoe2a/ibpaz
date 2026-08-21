<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A copia de um arquivo para o disco de destino nao foi gravada.
 *
 * Acontece na aprovacao de pre-cadastro, quando a foto sai do disco privado
 * para o disco de fotos de membro (em producao, local -> S3). Se a escrita no
 * destino falhar, a origem tem que continuar intacta — daí a excecao em vez
 * de um retorno silencioso: devolver `null` aqui seria indistinguivel de "nao
 * havia nada para mover", e o chamador apagaria o unico ponteiro para a foto
 * sem ela ter chegado em lugar nenhum.
 */
class FalhaAoMoverArquivo extends RuntimeException
{
    public function __construct(string $origem, string $destino)
    {
        parent::__construct("Falha ao copiar \"{$origem}\" para \"{$destino}\".");
    }
}
