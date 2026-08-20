<?php

namespace App\Enums;

/**
 * Cargo eclesiastico do membro.
 *
 * Os seis valores sao exatamente os que aparecem nas fichas do sistema antigo
 * (740 registros, 631 com cargo preenchido). Nao inventar cargo que a igreja
 * nao usa — se surgir um novo, entra aqui e no `deTextoLivre`.
 */
enum CargoEclesiastico: string
{
    case Membro = 'membro';
    case Cooperador = 'cooperador';
    case Diacono = 'diacono';
    case Presbitero = 'presbitero';
    case Missionario = 'missionario';
    case Pastor = 'pastor';

    public function rotulo(): string
    {
        return match ($this) {
            self::Membro => 'Membro',
            self::Cooperador => 'Cooperador',
            self::Diacono => 'Diácono',
            self::Presbitero => 'Presbítero',
            self::Missionario => 'Missionário',
            self::Pastor => 'Pastor',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Membro => 'neutral',
            self::Cooperador => 'info',
            self::Diacono => 'success',
            self::Presbitero => 'purple',
            self::Missionario => 'warning',
            self::Pastor => 'danger',
        };
    }

    /**
     * Converte o texto da planilha antiga no enum.
     *
     * Compara sem acento e sem caixa porque a mesma igreja escreveu
     * "Diácono", "DIACONO" e "diacono" em anos diferentes.
     */
    public static function deTextoLivre(?string $texto): ?self
    {
        if ($texto === null || trim($texto) === '') {
            return null;
        }

        $chave = self::semAcento(trim($texto));

        foreach (self::cases() as $caso) {
            if (self::semAcento($caso->rotulo()) === $chave) {
                return $caso;
            }
        }

        return null;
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

    private static function semAcento(string $texto): string
    {
        $convertido = iconv('UTF-8', 'ASCII//TRANSLIT', $texto);

        return mb_strtolower($convertido === false ? $texto : $convertido);
    }
}
