<?php

namespace App\Services\Financeiro;

use App\Models\Contribuicao;
use App\Models\Lancamento;
use Illuminate\Support\Collection;

/**
 * Partidas para o contador. Sai sem nome: contribuicao avulsa, que gera um lancamento
 * por pessoa, vira uma linha por tipo, conta e dia.
 */
class ExportacaoContabil
{
    /**
     * O que impede a exportacao. Melhor listar do que sair com coluna vazia.
     *
     * @return list<string>
     */
    public function pendencias(int $congregacaoId, string $inicio, string $fim): array
    {
        $faltas = [];

        foreach ($this->lancamentos($congregacaoId, $inicio, $fim) as $lancamento) {
            if (blank($lancamento->conta?->codigo_contabil)) {
                $faltas["Conta {$lancamento->conta?->nome}"] = true;
            }

            if ($lancamento->plano !== null && blank($lancamento->plano->codigo_contabil)) {
                $faltas["Plano {$lancamento->plano->codigo} {$lancamento->plano->nome}"] = true;
            }
        }

        $lista = array_keys($faltas);
        sort($lista);

        return $lista;
    }

    /**
     * @param  array{separador: string, data: string, decimal: string}  $formato
     */
    public function csv(int $congregacaoId, string $inicio, string $fim, array $formato): string
    {
        $saida = tmpfile();
        abort_if($saida === false, 500);
        fwrite($saida, "\xEF\xBB\xBF");
        fputcsv($saida, ['Data', 'Conta débito', 'Conta crédito', 'Valor', 'Histórico', 'Documento'], $formato['separador'], '"', '');

        foreach ($this->partidas($congregacaoId, $inicio, $fim) as $partida) {
            fputcsv($saida, [
                date($formato['data'], (int) strtotime($partida['data'])),
                $partida['debito'],
                $partida['credito'],
                number_format($partida['centavos'] / 100, 2, $formato['decimal'], ''),
                $this->seguro($partida['historico']),
                $this->seguro((string) $partida['documento']),
            ], $formato['separador'], '"', '');
        }

        rewind($saida);
        $conteudo = (string) stream_get_contents($saida);
        fclose($saida);

        return $conteudo;
    }

    /** @return list<array{data: string, debito: string, credito: string, centavos: int, historico: string, documento: string|null}> */
    private function partidas(int $congregacaoId, string $inicio, string $fim): array
    {
        $partidas = [];
        $consolidadas = [];
        $lancamentos = $this->lancamentos($congregacaoId, $inicio, $fim);
        $contribuicao = (new Contribuicao)->getMorphClass();

        foreach ($lancamentos as $lancamento) {
            $data = $lancamento->data_competencia->toDateString();
            $centavos = (int) round((float) $lancamento->valor * 100);
            $conta = (string) $lancamento->conta?->codigo_contabil;

            if ($lancamento->transferencia_id !== null) {
                // Uma partida por transferencia, montada na ponta que sai.
                if ($lancamento->tipo === 'saida') {
                    $destino = $lancamentos->first(fn (Lancamento $l): bool => $l->transferencia_id === $lancamento->transferencia_id && $l->tipo === 'entrada');
                    $partidas[] = $this->partida($data, (string) $destino?->conta?->codigo_contabil, $conta, $centavos, $lancamento->descricao, null);
                }

                continue;
            }

            $plano = (string) $lancamento->plano?->codigo_contabil;
            [$debito, $credito] = $lancamento->tipo === 'entrada' ? [$conta, $plano] : [$plano, $conta];

            if ($lancamento->origem_type === $contribuicao) {
                $chave = "{$data}|{$debito}|{$credito}";
                $consolidadas[$chave] ??= $this->partida($data, $debito, $credito, 0, (string) $lancamento->plano?->nome, null);
                $consolidadas[$chave]['centavos'] += $centavos;

                continue;
            }

            $partidas[] = $this->partida($data, $debito, $credito, $centavos, $lancamento->descricao, $lancamento->documento);
        }

        $todas = [...$partidas, ...array_values($consolidadas)];
        usort($todas, fn (array $a, array $b): int => $a['data'] <=> $b['data']);

        return $todas;
    }

    /** @return array{data: string, debito: string, credito: string, centavos: int, historico: string, documento: string|null} */
    private function partida(string $data, string $debito, string $credito, int $centavos, string $historico, ?string $documento): array
    {
        return ['data' => $data, 'debito' => $debito, 'credito' => $credito, 'centavos' => $centavos, 'historico' => $historico, 'documento' => $documento];
    }

    /** @return Collection<int, Lancamento> */
    private function lancamentos(int $congregacaoId, string $inicio, string $fim): Collection
    {
        return Lancamento::query()
            ->efetivos()
            ->where('congregacao_id', $congregacaoId)
            ->whereBetween('data_competencia', [$inicio, $fim])
            ->with(['conta:id,nome,codigo_contabil', 'plano:id,codigo,nome,codigo_contabil'])
            ->orderBy('data_competencia')
            ->get();
    }

    /** Planilha executa celula que comeca com `=`: o historico vem de texto digitado. */
    private function seguro(string $valor): string
    {
        return preg_match('/^[=+\-@\t\r]/', $valor) === 1 ? "'{$valor}" : $valor;
    }
}
