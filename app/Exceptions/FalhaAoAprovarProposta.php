<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Base comum das falhas de dado que podem interromper a aprovacao de UMA
 * proposta, sem que isso signifique um bug.
 *
 * `AprovarPreCadastro::aprovarEmLote()` captura esta classe — nao cada
 * subtipo em catches separados — para que aprovar 740 propostas em lote nunca
 * pare no meio por causa de uma unica linha problematica (CPF colidido, ficha
 * apagada, foto que nao copiou). A proposta que falhou fica reportada em
 * `ResultadoDoLote::conflitos`; as outras continuam.
 *
 * Uma quinta excecao de dominio que precise do mesmo tratamento so precisa
 * estender esta classe — nao editar o `catch` do lote de novo.
 */
abstract class FalhaAoAprovarProposta extends RuntimeException {}
