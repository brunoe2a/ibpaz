<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sexo` deixa de ser obrigatorio na ficha de membro.
 *
 * As 740 fichas do sistema antigo nao trazem o campo, e a aprovacao em lote
 * nao tem como perguntar 740 vezes. Inferir pelo primeiro nome foi descartado:
 * sao 509 primeiros nomes distintos e 398 aparecem uma unica vez — seria
 * palpite sobre dado pessoal, com a conferencia manual de volta no fim.
 *
 * A mudanca e coerente com o que a migration de `membros` ja declara: "quase
 * tudo e nullable de proposito (minimizacao LGPD)". A partir daqui o link
 * publico, onde a pessoa se declara, vira a fonte natural do dado.
 *
 * `candidatos_batismo.sexo` **continua obrigatorio** — aquela ficha e
 * preenchida com a pessoa presente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membros', function (Blueprint $tabela): void {
            $tabela->string('sexo', 1)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('membros', function (Blueprint $tabela): void {
            $tabela->string('sexo', 1)->nullable(false)->change();
        });
    }
};
