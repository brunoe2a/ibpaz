<?php

namespace App\Enums;

enum StatusEvento: string
{
    case Planejamento = 'planejamento';
    case InscricoesAbertas = 'inscricoes_abertas';
    case EmAndamento = 'em_andamento';
    case Concluido = 'concluido';
    case Cancelado = 'cancelado';

    public function rotulo(): string
    {
        return match ($this) {
            self::Planejamento => 'Planejamento',
            self::InscricoesAbertas => 'Inscrições abertas',
            self::EmAndamento => 'Em andamento',
            self::Concluido => 'Concluído',
            self::Cancelado => 'Cancelado',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Planejamento => 'neutral',
            self::InscricoesAbertas => 'success',
            self::EmAndamento => 'info',
            self::Concluido => 'purple',
            self::Cancelado => 'danger',
        };
    }

    /**
     * Evento fechado é somente leitura.
     *
     * Depois de concluído ou cancelado, ninguém lança inscrição, compra ou
     * movimento financeiro — o balanço do evento tem de parar de andar em algum
     * momento. Administrador continua podendo corrigir (ver EventoController).
     */
    public function bloqueiaLancamentos(): bool
    {
        return in_array($this, [self::Concluido, self::Cancelado], true);
    }

    public function aceitaInscricoes(): bool
    {
        return in_array(
            $this,
            [self::InscricoesAbertas, self::EmAndamento, self::Planejamento],
            true,
        );
    }

    /** Evento em planejamento aceita inscrição da secretaria, mas não fica aberto ao público. */
    public function aceitaInscricoesPublicas(): bool
    {
        return in_array($this, [self::InscricoesAbertas, self::EmAndamento], true);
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
