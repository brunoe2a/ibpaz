<?php

namespace App\Enums;

enum StatusMembro: string
{
    case Ativo = 'ativo';
    case Inativo = 'inativo';
    case Transferido = 'transferido';
    case Desligado = 'desligado';
    case Falecido = 'falecido';

    public function rotulo(): string
    {
        return match ($this) {
            self::Ativo => 'Ativo',
            self::Inativo => 'Inativo',
            self::Transferido => 'Transferido',
            self::Desligado => 'Desligado',
            self::Falecido => 'Falecido',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Ativo => 'success',
            self::Inativo => 'warning',
            self::Transferido => 'info',
            self::Desligado => 'danger',
            self::Falecido => 'neutral',
        };
    }

    /**
     * Status que contam como membro presente na igreja.
     *
     * Quem saiu (transferido, desligado, falecido) sai das estatisticas de
     * membresia — continua no cadastro, mas nao no numero.
     *
     * @return list<self>
     */
    public static function presentes(): array
    {
        return [self::Ativo, self::Inativo];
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
