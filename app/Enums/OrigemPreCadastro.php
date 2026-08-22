<?php

namespace App\Enums;

/**
 * De onde veio a proposta de ficha.
 *
 * Serve para a secretaria filtrar a fila: aprovar em lote a migracao do
 * sistema antigo e um trabalho; conferir uma por uma quem se cadastrou pelo
 * site e outro.
 */
enum OrigemPreCadastro: string
{
    case Importacao = 'importacao';
    case LinkPublico = 'link_publico';

    public function rotulo(): string
    {
        return match ($this) {
            self::Importacao => 'Importação',
            self::LinkPublico => 'Link público',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Importacao => 'info',
            self::LinkPublico => 'purple',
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
