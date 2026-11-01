<?php

namespace App\Support;

use App\Models\CandidatoBatismo;
use App\Models\EbdMatricula;
use App\Services\Infantil\CadastroDeCriancas;
use Illuminate\Support\Facades\DB;

/**
 * Registro unico das tabelas que apontam para uma pessoa com `membro_id` e `visitante_id`.
 *
 * Quem cria tabela assim acrescenta uma linha aqui e ganha a conversao de visitante em
 * membro e a anonimizacao, sem ninguem lembrar de mexer nos dois fluxos.
 */
final class VinculosDePessoa
{
    /**
     * Tabela e o que sai dela quando a pessoa pede exclusao. A linha continua, para a
     * contagem: quantos se inscreveram no retiro nao deixa de ser verdade.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function tabelas(): array
    {
        return [
            'evento_inscricoes' => [
                'nome_visitante' => null,
                'telefone_visitante' => null,
                'email' => null,
                'token' => null,
                'documento_hash' => null,
                'consentimento_ip' => null,
            ],
            'candidatos_batismo' => self::camposDaCandidatura(),
            'whatsapp_mensagens' => ['telefone' => null, 'texto' => null, 'erro' => null],
            'campanha_destinatarios' => ['nome' => 'Anonimizado', 'endereco' => null, 'erro' => null],
            // O valor fica, porque e dinheiro que entrou. Some so quem deu.
            'contribuicoes' => ['membro_id' => null, 'visitante_id' => null],
            // A linha sai em `aposAnonimizarResponsavel`, que avisa se a crianca ficou sozinha.
            'crianca_responsaveis' => ['nome' => null, 'telefone' => null],
            'contagem_itens' => ['membro_id' => null, 'visitante_id' => null],
            // O historico fica para os numeros da classe; some quem era.
            // Observacao e pedido de oracao citam gente: saem por `ibpaz:limpar-observacoes-de-pg`.
            'pg_participantes' => ['membro_id' => null, 'visitante_id' => null, 'observacoes' => null],
            'ebd_matriculas' => ['membro_id' => null, 'visitante_id' => null, 'chave_ativa' => null, 'status' => 'desistente'],
            'contribuicao_pagamentos' => [
                'membro_id' => null, 'visitante_id' => null, 'nome_informado' => null,
                'email' => null, 'consentimento_ip' => null,
            ],
        ];
    }

    /** O visitante virou membro: tudo que era dele passa para a ficha nova. */
    public static function repassar(int $visitanteId, int $membroId): void
    {
        foreach (array_keys(self::tabelas()) as $tabela) {
            DB::table($tabela)
                ->where('visitante_id', $visitanteId)
                ->update(['membro_id' => $membroId, 'visitante_id' => null]);
        }

        self::reatribuirChavesDaEbd($membroId);
    }

    /** A chave da matricula guardava o visitante. Se o membro ja estava na classe, fica a dele. */
    private static function reatribuirChavesDaEbd(int $membroId): void
    {
        foreach (EbdMatricula::query()->where('membro_id', $membroId)->where('chave_ativa', 'like', '%:v%')->get() as $matricula) {
            $chave = $matricula->chave();

            EbdMatricula::query()->where('chave_ativa', $chave)->exists()
                ? $matricula->update(['chave_ativa' => null, 'status' => 'transferida'])
                : $matricula->update(['chave_ativa' => $chave]);
        }
    }

    /** @param 'membro_id'|'visitante_id' $coluna */
    public static function anonimizar(string $coluna, int $id): void
    {
        CadastroDeCriancas::aposAnonimizarResponsavel($coluna, $id);

        DB::table('candidato_batismo_filhos')
            ->whereIn(
                'candidato_batismo_id',
                DB::table('candidatos_batismo')->where($coluna, $id)->select('id'),
            )
            ->delete();

        foreach (self::tabelas() as $tabela => $campos) {
            DB::table($tabela)->where($coluna, $id)->update($campos);
        }
    }

    /**
     * A candidatura guarda a mesma ficha do membro. `sexo` e `pertence_pg` nao aceitam
     * nulo e nao identificam ninguem sozinhos.
     *
     * @return array<string, mixed>
     */
    private static function camposDaCandidatura(): array
    {
        return [
            ...array_fill_keys(
                array_diff(CandidatoBatismo::camposComuns(), ['sexo', 'pertence_pg']),
                null,
            ),
            'nome' => 'Candidato anonimizado',
        ];
    }
}
