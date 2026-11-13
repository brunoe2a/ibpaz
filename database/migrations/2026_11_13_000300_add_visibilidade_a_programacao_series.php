<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Visibilidade na serie recorrente.
 *
 * So a ocorrencia tinha visibilidade, e o gerador cria as datas novas a partir da serie:
 * uma serie interna voltava a ter datas publicas (e a aparecer no site) quando o
 * horizonte de 12 meses avancava.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programacao_series', function (Blueprint $tabela): void {
            $tabela->string('visibilidade', 12)->default('publica')->after('setor_id');
        });

        $this->preencher();
    }

    public function down(): void
    {
        Schema::table('programacao_series', function (Blueprint $tabela): void {
            $tabela->dropColumn('visibilidade');
        });
    }

    /**
     * Cada serie herda a visibilidade da ocorrencia mais recente dela, que reflete o
     * ultimo "esta e as proximas". A editada a mao so conta se nao houver outra: ela
     * pode ser uma excecao de uma data so.
     */
    public function preencher(): void
    {
        foreach (DB::table('programacao_series')->pluck('id') as $serieId) {
            $ocorrencias = DB::table('programacoes')
                ->where('serie_id', $serieId)
                ->whereNull('deleted_at')
                ->orderBy('editada_manualmente')
                ->orderByDesc('data_inicio')
                ->orderByDesc('id');

            $visibilidade = $ocorrencias->value('visibilidade');

            if (in_array($visibilidade, ['publica', 'lideranca', 'interna'], true)) {
                DB::table('programacao_series')->where('id', $serieId)->update(['visibilidade' => $visibilidade]);
            }
        }
    }
};
