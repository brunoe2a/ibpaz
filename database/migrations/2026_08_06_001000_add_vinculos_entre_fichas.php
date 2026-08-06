<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Liga as fichas entre si, para a mesma pessoa não ser digitada duas vezes.
 *
 * Duas ligações novas:
 *
 * 1. **Cônjuge** — era só um nome escrito à mão. Quando o cônjuge também é
 *    membro da igreja (o caso comum), o texto vira um vínculo: mudou o nome
 *    dele no cadastro, mudou na ficha do outro.
 *
 * 2. **Candidato ao batismo** — a coluna `membro_id` já existia, mas só era
 *    preenchida *depois* do batismo. Passa a poder ser preenchida na
 *    inscrição: um membro já cadastrado que vai se batizar não redigita nada.
 *
 * Nenhuma coluna é apagada. `conjuge_nome` continua valendo para o cônjuge que
 * não é membro da IBPaz — que existe, e não pode ficar sem registro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membros', function (Blueprint $tabela): void {
            $tabela->foreignId('conjuge_membro_id')
                ->nullable()
                ->after('conjuge_nome')
                ->constrained('membros')
                // Se a ficha do cônjuge for apagada de vez, o vínculo se desfaz
                // sozinho — o campo de nome livre continua lá como memória.
                ->nullOnDelete();
        });

        Schema::table('candidatos_batismo', function (Blueprint $tabela): void {
            $tabela->foreignId('conjuge_membro_id')
                ->nullable()
                ->after('conjuge_nome')
                ->constrained('membros')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('membros', function (Blueprint $tabela): void {
            $tabela->dropForeign(['conjuge_membro_id']);
            $tabela->dropColumn('conjuge_membro_id');
        });

        Schema::table('candidatos_batismo', function (Blueprint $tabela): void {
            $tabela->dropForeign(['conjuge_membro_id']);
            $tabela->dropColumn('conjuge_membro_id');
        });
    }
};
