<?php

namespace App\Enums;

enum FormaFinanceira: string
{
    case Dinheiro = 'dinheiro';
    case Pix = 'pix';
    case Cartao = 'cartao';
    case Transferencia = 'transferencia';
    case Cheque = 'cheque';
    case Online = 'online';

    public function rotulo(): string
    {
        return match ($this) {
            self::Dinheiro => 'Dinheiro',
            self::Pix => 'Pix',
            self::Cartao => 'Cartão',
            self::Transferencia => 'Transferência',
            self::Cheque => 'Cheque',
            self::Online => 'Online',
        };
    }

    /** Inscricao guarda a forma em texto livre: Mercado Pago escreve "Saldo Mercado Pago". */
    public static function deTexto(?string $texto): self
    {
        $texto = mb_strtolower(trim((string) $texto));

        return match (true) {
            $texto === 'pix' => self::Pix,
            str_contains($texto, 'dinheiro') => self::Dinheiro,
            str_contains($texto, 'cheque') => self::Cheque,
            str_contains($texto, 'transfer') => self::Transferencia,
            str_contains($texto, 'mercado pago'), str_contains($texto, 'boleto') => self::Online,
            str_contains($texto, 'cart') => self::Cartao,
            default => self::Dinheiro,
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function paraSelect(): array
    {
        return array_map(
            fn (self $forma): array => ['value' => $forma->value, 'label' => $forma->rotulo()],
            self::cases(),
        );
    }
}
