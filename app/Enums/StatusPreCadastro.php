<?php

namespace App\Enums;

/**
 * Situacao de uma proposta de ficha na fila de aprovacao.
 *
 * `Pendente` e o unico estado que ocupa o `cpf_pendente` — ver o hook `saving`
 * do model `PreCadastro`, que e o que impede duas propostas abertas para a
 * mesma pessoa.
 */
enum StatusPreCadastro: string
{
    case Pendente = 'pendente';
    case Aprovado = 'aprovado';
    case Recusado = 'recusado';

    public function rotulo(): string
    {
        return match ($this) {
            self::Pendente => 'Pendente',
            self::Aprovado => 'Aprovado',
            self::Recusado => 'Recusado',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Pendente => 'warning',
            self::Aprovado => 'success',
            self::Recusado => 'danger',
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
