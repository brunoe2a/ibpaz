<?php

namespace App\Enums;

enum SituacaoVisitante: string
{
    case Novo = 'novo';
    case EmAcompanhamento = 'em_acompanhamento';
    case SemRetorno = 'sem_retorno';
    case Membro = 'membro';

    public function rotulo(): string
    {
        return match ($this) {
            self::Novo => 'Novo',
            self::EmAcompanhamento => 'Em acompanhamento',
            self::SemRetorno => 'Sem retorno',
            self::Membro => 'Virou membro',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Novo => 'info',
            self::EmAcompanhamento => 'warning',
            self::SemRetorno => 'neutral',
            self::Membro => 'success',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function paraSelect(): array
    {
        return array_map(
            fn (self $caso): array => ['value' => $caso->value, 'label' => $caso->rotulo()],
            self::cases(),
        );
    }
}
