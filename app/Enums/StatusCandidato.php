<?php

namespace App\Enums;

enum StatusCandidato: string
{
    case Inscrito = 'inscrito';
    case EmAulas = 'em_aulas';
    case Aprovado = 'aprovado';
    case Batizado = 'batizado';
    case Desistiu = 'desistiu';

    public function rotulo(): string
    {
        return match ($this) {
            self::Inscrito => 'Inscrito',
            self::EmAulas => 'Em aulas',
            self::Aprovado => 'Aprovado',
            self::Batizado => 'Batizado',
            self::Desistiu => 'Desistiu',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Inscrito => 'neutral',
            self::EmAulas => 'info',
            self::Aprovado => 'warning',
            self::Batizado => 'success',
            self::Desistiu => 'danger',
        };
    }

    /** Candidatos ainda em andamento (contam nos indicadores). */
    public function emAndamento(): bool
    {
        return in_array($this, [self::Inscrito, self::EmAulas, self::Aprovado], true);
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
