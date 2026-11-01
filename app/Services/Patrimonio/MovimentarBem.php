<?php

namespace App\Services\Patrimonio;

use App\Models\Bem;
use App\Models\BemMovimento;
use App\Models\FinanceiroConfiguracao;
use App\Models\Lancamento;
use App\Models\PlanoConta;
use App\Models\User;
use App\Services\Financeiro\LivroCaixa;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Historico e bem mudam juntos, dentro de uma transacao, ou nada muda. */
class MovimentarBem
{
    private const ALCADA_PADRAO = '1000.00';

    public function __construct(private readonly LivroCaixa $livro) {}

    /** @param array{congregacao_id: int, setor_id: int|null, observacao?: string|null} $dados */
    public function transferir(Bem $bem, array $dados, User $autor): void
    {
        $this->emUso($bem);

        $this->registrar($bem, 'transferencia', [
            'origem_setor_id' => $bem->setor_id,
            'destino_setor_id' => $dados['setor_id'],
            'origem_congregacao_id' => $bem->congregacao_id,
            'destino_congregacao_id' => $dados['congregacao_id'],
            'observacao' => $dados['observacao'] ?? null,
        ], [
            'setor_id' => $dados['setor_id'],
            'congregacao_id' => $dados['congregacao_id'],
            // Departamento e da congregacao de origem.
            'departamento_id' => $dados['congregacao_id'] === $bem->congregacao_id ? $bem->departamento_id : null,
        ], $autor);
    }

    /** @param array{membro_id?: int|null, pessoa?: string|null, previsao_devolucao: string, observacao?: string|null} $dados */
    public function emprestar(Bem $bem, array $dados, User $autor): void
    {
        $this->exigirStatus($bem, 'ativo', 'Só bem ativo pode ser emprestado.');

        $this->registrar($bem, 'emprestimo', [
            'destino_membro_id' => $dados['membro_id'] ?? null,
            'destino_pessoa' => $dados['pessoa'] ?? null,
            'previsao_devolucao' => $dados['previsao_devolucao'],
            'observacao' => $dados['observacao'] ?? null,
        ], ['status' => 'emprestado', 'previsao_devolucao' => $dados['previsao_devolucao']], $autor);
    }

    public function devolver(Bem $bem, User $autor): void
    {
        $this->exigirStatus($bem, 'emprestado', 'Este bem não está emprestado.');
        $this->registrar($bem, 'devolucao', [], ['status' => 'ativo', 'previsao_devolucao' => null], $autor);
    }

    public function enviarParaManutencao(Bem $bem, User $autor, ?string $observacao = null): void
    {
        $this->exigirStatus($bem, 'ativo', 'Só bem ativo pode ir para manutenção.');
        $this->registrar($bem, 'manutencao', ['observacao' => $observacao], ['status' => 'em_manutencao'], $autor);
    }

    public function retornar(Bem $bem, User $autor): void
    {
        $this->exigirStatus($bem, 'em_manutencao', 'Este bem não está em manutenção.');
        $this->registrar($bem, 'retorno', [], ['status' => 'ativo'], $autor);
    }

    /**
     * Acima da alcada a baixa fica pedida, e quem aprova e outra pessoa.
     *
     * @param  array{motivo: string, valor?: string|float|null, observacao?: string|null}  $dados
     * @return bool se a baixa aconteceu agora
     */
    public function baixar(Bem $bem, array $dados, User $autor): bool
    {
        $this->emUso($bem);

        if ((float) $bem->valor_aquisicao > $this->alcada()) {
            if ($bem->baixa_solicitada_por === null) {
                $bem->update(['baixa_solicitada_por' => $autor->id, 'motivo_baixa' => $dados['motivo'], 'valor_baixa' => $dados['valor'] ?? null]);

                return false;
            }

            if ($bem->baixa_solicitada_por === $autor->id) {
                throw ValidationException::withMessages(['motivo' => 'Outra pessoa precisa aprovar esta baixa.']);
            }
        }

        $this->registrar($bem, 'baixa', ['observacao' => $dados['observacao'] ?? null], [
            'status' => 'baixado',
            'baixado_em' => now('America/Cuiaba')->toDateString(),
            'motivo_baixa' => $dados['motivo'],
            'valor_baixa' => $dados['valor'] ?? null,
            'previsao_devolucao' => null,
        ], $autor);

        return true;
    }

    /** Venda vira entrada num clique, e o segundo clique nao lanca de novo. */
    public function lancarVenda(Bem $bem, int $contaId, User $autor): Lancamento
    {
        return DB::transaction(function () use ($bem, $contaId, $autor): Lancamento {
            $atual = Bem::query()->lockForUpdate()->whereKey($bem->id)->sole();

            if ($atual->motivo_baixa !== 'venda' || $atual->status !== 'baixado' || (float) $atual->valor_baixa <= 0) {
                throw ValidationException::withMessages(['conta_id' => 'Só baixa por venda, com valor, gera entrada.']);
            }

            if ($atual->lancamento_baixa_id !== null) {
                throw ValidationException::withMessages(['conta_id' => 'A entrada desta venda já foi lançada.']);
            }

            $hoje = now('America/Cuiaba')->toDateString();
            $lancamento = $this->livro->registrar([
                'congregacao_id' => $atual->congregacao_id,
                'conta_id' => $contaId,
                'plano_conta_id' => $this->planoDaVenda(),
                'tipo' => 'entrada',
                'valor' => $atual->valor_baixa,
                'data_competencia' => $hoje,
                'data_pagamento' => $hoje,
                'descricao' => "Venda do bem {$atual->plaqueta}",
                'origem_type' => $atual->getMorphClass(),
                'origem_id' => $atual->id,
            ], $autor);

            $atual->update(['lancamento_baixa_id' => $lancamento->id]);

            return $lancamento;
        });
    }

    private function alcada(): float
    {
        return (float) (FinanceiroConfiguracao::atual()->patrimonio_alcada_baixa ?? self::ALCADA_PADRAO);
    }

    private function planoDaVenda(): int
    {
        $plano = FinanceiroConfiguracao::atual()->patrimonio_plano_venda_id
            ?? PlanoConta::query()->where('aceita_lancamento', true)->where('nome', 'like', 'Outras%')->where('tipo', 'receita')->value('id');

        if ($plano === null) {
            throw ValidationException::withMessages(['conta_id' => 'Escolha a conta do plano para vendas nas configurações do patrimônio.']);
        }

        return (int) $plano;
    }

    /**
     * @param  array<string, mixed>  $movimento
     * @param  array<string, mixed>  $mudancas
     */
    private function registrar(Bem $bem, string $tipo, array $movimento, array $mudancas, User $autor): void
    {
        DB::transaction(function () use ($bem, $tipo, $movimento, $mudancas, $autor): void {
            BemMovimento::create([
                ...$movimento,
                'bem_id' => $bem->id,
                'tipo' => $tipo,
                'data' => now('America/Cuiaba')->toDateString(),
                'autor_id' => $autor->id,
            ]);

            $bem->update($mudancas);
        });
    }

    private function emUso(Bem $bem): void
    {
        if ($bem->status === 'baixado') {
            throw ValidationException::withMessages(['status' => 'Bem baixado não se movimenta.']);
        }
    }

    private function exigirStatus(Bem $bem, string $status, string $mensagem): void
    {
        if ($bem->status !== $status) {
            throw ValidationException::withMessages(['status' => $mensagem]);
        }
    }
}
