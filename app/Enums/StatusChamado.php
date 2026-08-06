<?php

namespace App\Enums;

enum StatusChamado: string
{
    case Aberto = 'aberto';
    case EmAndamento = 'em_andamento';
    case Concluido = 'concluido';
    case Cancelado = 'cancelado';

    public function rotulo(): string
    {
        return match ($this) {
            self::Aberto => 'Aberto',
            self::EmAndamento => 'Em andamento',
            self::Concluido => 'Concluído',
            self::Cancelado => 'Cancelado',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Aberto => 'warning',
            self::EmAndamento => 'info',
            self::Concluido => 'success',
            self::Cancelado => 'neutral',
        };
    }

    /** O chamado ainda está na fila da manutenção? */
    public function emAberto(): bool
    {
        return in_array($this, [self::Aberto, self::EmAndamento], true);
    }

    /**
     * Fluxo permitido: aberto → em andamento → concluído.
     * Cancelar é possível a qualquer momento, desde que o chamado esteja aberto.
     *
     * @return list<self>
     */
    public function proximosPossiveis(): array
    {
        return match ($this) {
            self::Aberto => [self::EmAndamento, self::Concluido, self::Cancelado],
            self::EmAndamento => [self::Concluido, self::Cancelado],
            // Chamado fechado não reabre por engano — só reabrindo de propósito.
            self::Concluido, self::Cancelado => [self::Aberto],
        };
    }

    public function permiteIrPara(self $destino): bool
    {
        return in_array($destino, $this->proximosPossiveis(), true);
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
