<?php

namespace App\Services\Financeiro;

use App\Enums\FormaFinanceira;
use App\Enums\TipoMovimentoEvento;
use App\Models\ContaFinanceira;
use App\Models\EventoInscricao;
use App\Models\EventoMovimento;
use App\Models\FinanceiroConfiguracao;
use App\Models\Lancamento;
use App\Models\PlanoConta;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * O evento segue sendo a origem. O livro recebe uma copia, e so do que aconteceu a
 * partir de `data_inicio`: o saldo inicial informado pela tesouraria ja contem o resto.
 * Falta de configuracao nunca atrapalha o evento: o movimento segue e nada e espelhado.
 */
class EspelhoDoEvento
{
    /** Codigos do plano-base. `planos_por_categoria` sobrepoe, categoria por categoria. */
    private const PLANOS = [
        'entrada' => ['cantina' => '1.06', 'padrao' => '1.05'],
        'saida' => ['padrao' => '2.07'],
    ];

    public function __construct(private readonly LivroCaixa $livro) {}

    public function espelhar(EventoMovimento $movimento, ?User $autor): void
    {
        $configuracao = FinanceiroConfiguracao::atual();

        if ($configuracao === null || $movimento->data->toDateString() < $configuracao->data_inicio->toDateString()) {
            return;
        }

        $evento = $movimento->evento;
        $forma = $this->forma($movimento);
        $conta = $this->conta($configuracao, $evento->congregacao_id, $forma);
        $plano = $this->plano($configuracao, $movimento);

        if ($conta === null || $plano === null) {
            Log::warning('Movimento de evento sem espelho: faltou conta ou plano', ['movimento' => $movimento->id]);

            return;
        }

        $this->livro->registrar([
            'congregacao_id' => $evento->congregacao_id,
            'conta_id' => $conta->id,
            'plano_conta_id' => $plano->id,
            'departamento_id' => $evento->departamento_id,
            'tipo' => $movimento->tipo === TipoMovimentoEvento::Entrada ? 'entrada' : 'saida',
            'valor' => $movimento->valor,
            'data_competencia' => $this->livro->competenciaAberta($evento->congregacao_id, $movimento->data->toDateString()),
            'forma' => $forma->value,
            'descricao' => mb_substr("{$evento->nome}: {$movimento->descricao}", 0, 255),
            'origem_type' => $movimento->getMorphClass(),
            'origem_id' => $movimento->id,
        ], $autor, confirmouFundo: true);
    }

    /** Devolve se havia espelho: sem ele, o valor nunca entrou no livro. */
    public function estornar(int $movimentoId, ?User $autor): bool
    {
        $espelho = $this->espelhoDe($movimentoId);

        if ($espelho === null) {
            return false;
        }

        $this->livro->estornar($espelho, $autor);

        return true;
    }

    /**
     * Sincronizar apaga e recria o movimento. Se nada mudou no dinheiro, o espelho so
     * passa a apontar para o novo: estornar e relancar a cada edicao sujaria o livro.
     */
    public function substituir(?EventoMovimento $anterior, ?EventoMovimento $novo, ?User $autor): void
    {
        $espelho = $anterior === null ? null : $this->espelhoDe($anterior->id);

        if ($anterior !== null && $novo !== null
            && $anterior->tipo === $novo->tipo
            && (string) $anterior->valor === (string) $novo->valor) {
            // Sem espelho, o valor e anterior ao financeiro e ja esta no saldo inicial.
            $espelho?->update(['origem_id' => $novo->id]);

            return;
        }

        if ($espelho !== null) {
            $this->livro->estornar($espelho, $autor);
        }

        if ($novo !== null) {
            $this->espelhar($novo, $autor);
        }
    }

    private function espelhoDe(int $movimentoId): ?Lancamento
    {
        return Lancamento::query()
            ->where('origem_type', (new EventoMovimento)->getMorphClass())
            ->where('origem_id', $movimentoId)
            ->where('status', Lancamento::REALIZADO)
            ->whereNull('estorno_de_id')
            ->first();
    }

    private function forma(EventoMovimento $movimento): FormaFinanceira
    {
        $origem = $movimento->origem;

        return $origem instanceof EventoInscricao
            ? FormaFinanceira::deTexto($origem->forma_pagamento)
            : FormaFinanceira::Dinheiro;
    }

    private function conta(FinanceiroConfiguracao $configuracao, int $congregacaoId, FormaFinanceira $forma): ?ContaFinanceira
    {
        $padroes = $configuracao->contas_padrao ?? [];
        $id = $padroes[$congregacaoId][$forma->value] ?? null;

        return ContaFinanceira::query()
            ->where('congregacao_id', $congregacaoId)
            ->where('ativa', true)
            ->when($id !== null, fn ($q) => $q->whereKey($id))
            ->orderBy('id')
            ->first();
    }

    private function plano(FinanceiroConfiguracao $configuracao, EventoMovimento $movimento): ?PlanoConta
    {
        $lado = $movimento->tipo === TipoMovimentoEvento::Entrada ? 'entrada' : 'saida';
        $categoria = $movimento->categoria->value;

        $codigo = $configuracao->planos_por_categoria[$lado][$categoria]
            ?? self::PLANOS[$lado][$categoria]
            ?? self::PLANOS[$lado]['padrao'];

        return PlanoConta::query()->where('codigo', $codigo)->first();
    }
}
