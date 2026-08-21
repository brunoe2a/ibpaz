<?php

namespace App\Exceptions;

/**
 * Duas fichas disputando o mesmo CPF.
 *
 * Acontece em dois lugares, e os dois **capturam** a excecao — nenhum deixa
 * o erro cru de banco (`QueryException` no indice unico) subir pra tela:
 *
 * - `BatismoController::registrar()` volta com a mensagem no campo `cpf`;
 * - `PreCadastroController::aprovar()` (via a base `FalhaAoAprovarProposta`
 *   que `AprovarPreCadastro` compartilha entre `criar()` e `atualizar()`)
 *   faz o mesmo, e alem disso oferece o vinculo direto com a ficha que ja
 *   existe (`membroExistenteId`/`membroExistenteNome` abaixo) — a promessa
 *   da spec de "vincular em vez de duplicar" pra esse fluxo.
 *
 * O batismo fica so na mensagem: candidato duplicado por CPF e mais raro
 * (a turma inteira ja passou por uma inscricao com CPF), e o revisor esta a
 * um clique da listagem de membros pra confirmar a mesma pessoa.
 */
class ConflitoDeCpf extends FalhaAoAprovarProposta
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
