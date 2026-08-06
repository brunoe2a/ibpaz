<?php

namespace App\Services;

use App\Enums\CategoriaMovimentoEvento;
use App\Enums\StatusInscricao;
use App\Enums\TipoMovimentoEvento;
use App\Models\Evento;
use App\Models\EventoCantinaItem;
use App\Models\EventoCompra;
use App\Models\EventoInscricao;
use App\Models\EventoMovimento;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * O financeiro do evento reflete o que aconteceu nas outras abas.
 *
 * Inscrição paga vira entrada, compra paga vira saída, cantina vendida vira
 * entrada. A regra que sustenta tudo é: **cada origem tem no máximo um
 * movimento vivo**. Por isso os lançamentos automáticos são sempre
 * "sincronizados" (apaga o anterior daquela origem e grava o novo) em vez de
 * empilhados — do contrário, editar o valor de uma inscrição duas vezes deixaria
 * o saldo contando as três versões.
 *
 * O vínculo é pela relação polimórfica `origem`, não pelo texto da descrição:
 * texto muda, id não.
 */
class FinanceiroDoEvento
{
    /** Inscrição paga → entrada. Valor zero (ou cancelada) → nenhum movimento. */
    public function sincronizarInscricao(EventoInscricao $inscricao, ?User $responsavel = null): void
    {
        $valor = (float) $inscricao->valor_pago;
        $gera = $valor > 0 && $inscricao->status !== StatusInscricao::Cancelada;

        $this->sincronizar(
            evento: $inscricao->evento,
            origem: $inscricao,
            gera: $gera,
            tipo: TipoMovimentoEvento::Entrada,
            categoria: CategoriaMovimentoEvento::Inscricao,
            descricao: 'Inscrição de '.$inscricao->nome(),
            valor: $valor,
            data: $inscricao->data_inscricao->format('Y-m-d'),
            responsavel: $responsavel,
        );
    }

    /**
     * Cancelar inscrição confirmada estorna o valor.
     *
     * O estorno é uma **saída nova**, não a remoção da entrada: o dinheiro
     * entrou de verdade e depois saiu de verdade, e o relatório precisa contar
     * as duas coisas.
     */
    public function estornarInscricao(EventoInscricao $inscricao, ?User $responsavel = null): ?EventoMovimento
    {
        $valor = (float) $inscricao->valor_pago;

        if ($valor <= 0) {
            return null;
        }

        return EventoMovimento::create([
            'evento_id' => $inscricao->evento_id,
            'tipo' => TipoMovimentoEvento::Saida,
            'categoria' => CategoriaMovimentoEvento::Inscricao,
            'descricao' => 'Estorno da inscrição de '.$inscricao->nome(),
            'valor' => $valor,
            'data' => now()->format('Y-m-d'),
            'registrado_por' => $responsavel?->getKey(),
        ]);
    }

    /** Item comprado com valor pago → saída. */
    public function sincronizarCompra(EventoCompra $compra, ?User $responsavel = null): void
    {
        $this->sincronizar(
            evento: $compra->evento,
            origem: $compra,
            gera: $compra->geraSaida(),
            tipo: TipoMovimentoEvento::Saida,
            categoria: CategoriaMovimentoEvento::Compra,
            descricao: 'Compra: '.$compra->item,
            valor: (float) $compra->valor_pago,
            data: now()->format('Y-m-d'),
            responsavel: $responsavel,
        );
    }

    /** Produto vendido na cantina → entrada com o total do produto. */
    public function sincronizarCantina(EventoCantinaItem $item, ?User $responsavel = null): void
    {
        $total = $item->total();

        $this->sincronizar(
            evento: $item->evento,
            origem: $item,
            gera: $total > 0,
            tipo: TipoMovimentoEvento::Entrada,
            categoria: CategoriaMovimentoEvento::Cantina,
            descricao: 'Cantina: '.$item->produto.' ('.$item->quantidade_vendida.' un.)',
            valor: $total,
            data: now()->format('Y-m-d'),
            responsavel: $responsavel,
        );
    }

    /**
     * Resumo financeiro do evento.
     *
     * @return array<string, mixed>
     */
    public function resumo(Evento $evento): array
    {
        $movimentos = $evento->movimentos()->get();

        $entradas = $movimentos
            ->where('tipo', TipoMovimentoEvento::Entrada)
            ->sum(fn (EventoMovimento $m): float => (float) $m->valor);

        $saidas = $movimentos
            ->where('tipo', TipoMovimentoEvento::Saida)
            ->sum(fn (EventoMovimento $m): float => (float) $m->valor);

        $porCategoria = [];

        foreach ($movimentos as $movimento) {
            $chave = $movimento->categoria->value;
            $porCategoria[$chave] ??= [
                'categoria' => $movimento->categoria->rotulo(),
                'entradas' => 0.0,
                'saidas' => 0.0,
            ];

            $campo = $movimento->tipo === TipoMovimentoEvento::Entrada ? 'entradas' : 'saidas';
            $porCategoria[$chave][$campo] += (float) $movimento->valor;
        }

        return [
            'entradas' => round((float) $entradas, 2),
            'saidas' => round((float) $saidas, 2),
            'saldo' => round((float) $entradas - (float) $saidas, 2),
            'por_categoria' => array_values($porCategoria),
        ];
    }

    /**
     * Apaga o movimento anterior daquela origem e grava o novo, se houver.
     */
    private function sincronizar(
        Evento $evento,
        Model $origem,
        bool $gera,
        TipoMovimentoEvento $tipo,
        CategoriaMovimentoEvento $categoria,
        string $descricao,
        float $valor,
        string $data,
        ?User $responsavel,
    ): void {
        EventoMovimento::query()
            ->where('origem_type', $origem->getMorphClass())
            ->where('origem_id', $origem->getKey())
            ->delete();

        if (! $gera) {
            return;
        }

        EventoMovimento::create([
            'evento_id' => $evento->getKey(),
            'tipo' => $tipo,
            'categoria' => $categoria,
            'descricao' => $descricao,
            'valor' => $valor,
            'data' => $data,
            'origem_type' => $origem->getMorphClass(),
            'origem_id' => $origem->getKey(),
            'registrado_por' => $responsavel?->getKey(),
        ]);
    }
}
