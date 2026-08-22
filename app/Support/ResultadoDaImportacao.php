<?php

namespace App\Support;

/**
 * O que aconteceu numa importacao de planilha.
 *
 * Existe para o teste poder afirmar sobre numeros e avisos em vez de sobre o
 * texto que o comando imprime. O console e apresentacao; isto e o fato.
 */
class ResultadoDaImportacao
{
    public int $lidos = 0;

    public int $criados = 0;

    public int $atualizados = 0;

    /** Ja existe ficha de membro com aquele CPF. */
    public int $pulados = 0;

    /** Nao entrou de jeito nenhum — sem CPF ou com CPF invalido. */
    public int $rejeitados = 0;

    /**
     * Casos que precisam de olho humano depois da importacao.
     *
     * @var list<array{linha: int, nome: string, motivo: string}>
     */
    public array $avisos = [];

    public function avisar(int $linha, string $nome, string $motivo): void
    {
        $this->avisos[] = ['linha' => $linha, 'nome' => $nome, 'motivo' => $motivo];
    }

    public function somar(self $outro): void
    {
        $this->lidos += $outro->lidos;
        $this->criados += $outro->criados;
        $this->atualizados += $outro->atualizados;
        $this->pulados += $outro->pulados;
        $this->rejeitados += $outro->rejeitados;
        $this->avisos = [...$this->avisos, ...$outro->avisos];
    }
}
