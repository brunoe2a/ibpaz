<?php

namespace App\Enums;

enum EstadoCivil: string
{
    case Solteiro = 'solteiro';
    case Casado = 'casado';
    case Divorciado = 'divorciado';
    case Viuvo = 'viuvo';
    case Outro = 'outro';

    public function rotulo(): string
    {
        return match ($this) {
            self::Solteiro => 'Solteiro(a)',
            self::Casado => 'Casado(a)',
            self::Divorciado => 'Divorciado(a)',
            self::Viuvo => 'Viúvo(a)',
            self::Outro => 'Outro',
        };
    }

    /**
     * O bloco "Família" da ficha física só é preenchido por casados.
     */
    public function habilitaBlocoFamilia(): bool
    {
        return $this === self::Casado;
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
