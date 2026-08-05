<?php

namespace App\Enums;

enum FormaEntrada: string
{
    case Batismo = 'batismo';
    case Transferencia = 'transferencia';
    case Aclamacao = 'aclamacao';
    case CadastroInicial = 'cadastro_inicial';

    public function rotulo(): string
    {
        return match ($this) {
            self::Batismo => 'Batismo',
            self::Transferencia => 'Transferência',
            self::Aclamacao => 'Aclamação',
            self::CadastroInicial => 'Cadastro inicial',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Batismo => 'info',
            self::Transferencia => 'purple',
            self::Aclamacao => 'success',
            self::CadastroInicial => 'neutral',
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
