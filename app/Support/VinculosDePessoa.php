<?php

namespace App\Support;

use App\Models\CandidatoBatismo;
use App\Models\EbdMatricula;
use App\Models\SiteLider;
use App\Services\ImagemDoSite;
use App\Services\Infantil\CadastroDeCriancas;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Registro unico das tabelas que apontam para uma pessoa com `membro_id` e `visitante_id`.
 *
 * Quem cria tabela assim acrescenta uma linha aqui e ganha a conversao de visitante em
 * membro e a anonimizacao, sem ninguem lembrar de mexer nos dois fluxos.
 */
final class VinculosDePessoa
{
    /** Atendimento pastoral nao fica para a contagem: a exclusao e de verdade. */
    private const APAGADAS = ['gabinete_agendamentos', 'gabinete_atendimentos', 'gabinete_acompanhamentos'];

    /**
     * Apontam para a pessoa sem guardar copia de dado pessoal: a ficha anonimizada ja
     * responde por elas. Tabela nova com coluna de pessoa entra aqui, em `tabelas()` ou
     * em `TRATADAS_A_PARTE`, e o teste de auditoria derruba quem esquecer.
     */
    public const SO_REFERENCIA = [
        'album_foto_membros', 'departamento_lideres', 'departamento_participantes', 'ebd_classe_professores',
        'escala_refeicao_equipe', 'escalas_refeicao', 'evento_equipe_membros', 'membro_rostos', 'parabens_enviados',
        'pg_lideres', 'pg_redes', 'pg_regioes', 'programacao_responsaveis', 'visitante_acompanhamentos', 'visitante_visitas',
    ];

    /** Tem regra propria em `anonimizar()` ou no comando `ibpaz:anonimizar-membro`. */
    public const TRATADAS_A_PARTE = [
        'bens', 'bem_movimentos', 'pequenos_grupos', 'transferencias_saida', 'membro_filhos', 'membro_historico_status',
        'membros', 'pre_cadastros', 'site_lideres', 'users', 'visitantes',
    ];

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
                'observacoes' => null,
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
            // Estas nao se anonimizam: ver `APAGADAS`.
            'gabinete_agendamentos' => [],
            'gabinete_atendimentos' => [],
            'gabinete_acompanhamentos' => [],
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

        // O patrimonio aponta para a pessoa por outro nome de coluna.
        if ($coluna === 'membro_id') {
            DB::table('bens')->where('responsavel_membro_id', $id)->update(['responsavel_membro_id' => null]);
            DB::table('bem_movimentos')->where('destino_membro_id', $id)->update(['destino_membro_id' => null, 'destino_pessoa' => 'Anonimizado', 'observacao' => null]);
            // O endereco do PG era a casa dela.
            DB::table('pequenos_grupos')->where('anfitriao_membro_id', $id)->update(['anfitriao_membro_id' => null, 'endereco' => null, 'bairro' => null, 'lat' => null, 'lng' => null]);
            DB::table('transferencias_saida')->where('membro_id', $id)->update(['observacoes' => null]);

            // A lideranca do site guarda nome, foto e apresentacao da pessoa: some do ar
            // junto com a ficha, e a foto sai do disco.
            $fotos = DB::table('site_lideres')->where('membro_id', $id)->whereNotNull('foto')->pluck('foto');
            foreach ($fotos as $foto) {
                app(ImagemDoSite::class)->apagar((string) $foto);
            }
            $lideres = DB::table('site_lideres')->where('membro_id', $id)->pluck('id');
            DB::table('site_lideres')->whereIn('id', $lideres)->update([
                'membro_id' => null, 'nome' => 'Anonimizado', 'descricao' => null, 'foto' => null, 'instagram' => null, 'ativo' => false,
            ]);

            // O log do lider guarda nome (as vezes "Pr. Fulano", que a varredura pelo
            // nome da ficha nao acha), descricao e Instagram: sai inteiro.
            Activity::query()
                ->where('subject_type', (new SiteLider)->getMorphClass())
                ->whereIn('subject_id', $lideres)
                ->delete();

            // O nome dela tambem esta na ficha e na candidatura de quem foi casado com ela.
            $conjuge = ['conjuge_membro_id' => null, 'conjuge_nome' => null, 'conjuge_escolaridade' => null, 'conjuge_profissao' => null, 'conjuge_religiao' => null];
            DB::table('membros')->where('conjuge_membro_id', $id)->update($conjuge);
            DB::table('candidatos_batismo')->where('conjuge_membro_id', $id)->update($conjuge);
        }

        // Reserva na agenda antes do agendamento, que guarda o vinculo.
        DB::table('programacoes')
            ->whereIn('id', DB::table('gabinete_agendamentos')->where($coluna, $id)->whereNotNull('programacao_id')->select('programacao_id'))
            ->delete();

        foreach (self::tabelas() as $tabela => $campos) {
            if (in_array($tabela, self::APAGADAS, true)) {
                DB::table($tabela)->where($coluna, $id)->delete();
            } else {
                DB::table($tabela)->where($coluna, $id)->update($campos);
            }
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
