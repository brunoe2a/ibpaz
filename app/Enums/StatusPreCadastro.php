<?php

namespace App\Enums;

/**
 * Situacao de uma proposta de ficha na fila de aprovacao.
 *
 * `Pendente` e o unico estado que ocupa o `cpf_pendente` — ver o hook `saving`
 * do model `PreCadastro`, que e o que impede duas propostas abertas para a
 * mesma pessoa.
 *
 * `Quarentena` existe por um motivo estreito: quando o link publico recebe
 * uma ficha com identidade **nao confirmada** (CPF sem a data de nascimento
 * batendo) para um CPF que ja tem proposta pendente, a ficha nao pode
 * sobrescrever a pendente — mas tambem nao pode simplesmente sumir (isso
 * apagaria em silencio o envio de qualquer visitante que so errou a propria
 * data de nascimento). `Quarentena` grava a ficha inteira, fora do
 * `scopePendentes()` e do unique de `cpf_pendente`, visivel na fila para a
 * secretaria decidir. Ver `PreCadastroPublicoController::enviar()`.
 */
enum StatusPreCadastro: string
{
    case Pendente = 'pendente';
    case Aprovado = 'aprovado';
    case Recusado = 'recusado';
    case Quarentena = 'quarentena';

    public function rotulo(): string
    {
        return match ($this) {
            self::Pendente => 'Pendente',
            self::Aprovado => 'Aprovado',
            self::Recusado => 'Recusado',
            self::Quarentena => 'Em quarentena',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Pendente => 'warning',
            self::Aprovado => 'success',
            self::Recusado => 'danger',
            self::Quarentena => 'purple',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function paraSelect(): array
    {
        return array_map(
            fn (self $caso): array => ['value' => $caso->value, 'label' => $caso->rotulo()],
            self::cases(),
        );
    }
}
