<?php

namespace App\Enums;

/**
 * Categorias do financeiro de um evento.
 *
 * `Inscricao`, `Compra` e `Cantina` são lançadas **pelo sistema** quando uma
 * inscrição é paga, um item é comprado ou a cantina fecha o caixa — por isso
 * `geradaPeloSistema()`: a tela não deixa lançar à mão o que já é automático,
 * senão o valor entra duas vezes.
 */
enum CategoriaMovimentoEvento: string
{
    case Inscricao = 'inscricao';
    case Cantina = 'cantina';
    case Oferta = 'oferta';
    case Compra = 'compra';
    case Decoracao = 'decoracao';
    case Outro = 'outro';

    public function rotulo(): string
    {
        return match ($this) {
            self::Inscricao => 'Inscrição',
            self::Cantina => 'Cantina',
            self::Oferta => 'Oferta',
            self::Compra => 'Compra',
            self::Decoracao => 'Decoração',
            self::Outro => 'Outro',
        };
    }

    public function geradaPeloSistema(): bool
    {
        return in_array($this, [self::Inscricao, self::Compra, self::Cantina], true);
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

    /**
     * Só as categorias que a secretaria pode lançar à mão.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function paraSelectManual(): array
    {
        return array_values(array_map(
            fn (self $caso): array => ['value' => $caso->value, 'label' => $caso->rotulo()],
            array_filter(self::cases(), fn (self $caso): bool => ! $caso->geradaPeloSistema()),
        ));
    }
}
