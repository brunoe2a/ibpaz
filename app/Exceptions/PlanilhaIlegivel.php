<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A planilha nao tem a forma que a importacao espera.
 *
 * Na pratica: nao existe linha que sirva de cabecalho, ou o arquivo nao abre.
 * Melhor parar com mensagem clara do que importar 300 linhas em branco.
 */
class PlanilhaIlegivel extends RuntimeException {}
