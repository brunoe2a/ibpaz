<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vitrine do departamento no site institucional (ministerios).
 *
 * `site_imagem` guarda so o UUID de ImagemDoSite; o cargo do lider e exclusivo
 * da vitrine e fica na propria linha de `departamento_lideres`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departamentos', function (Blueprint $tabela): void {
            $tabela->boolean('exibir_no_site')->default(false)->after('ativo');
            $tabela->string('site_rotulo', 40)->nullable()->after('exibir_no_site');
            $tabela->string('site_publico', 40)->nullable()->after('site_rotulo');
            $tabela->string('site_lema', 120)->nullable()->after('site_publico');
            $tabela->string('site_horario', 120)->nullable()->after('site_lema');
            $tabela->text('site_descricao')->nullable()->after('site_horario');
            $tabela->uuid('site_imagem')->nullable()->after('site_horario');
            $tabela->unsignedSmallInteger('site_ordem')->default(0)->after('site_imagem');
        });

        Schema::table('departamento_lideres', function (Blueprint $tabela): void {
            $tabela->string('cargo', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('departamento_lideres', function (Blueprint $tabela): void {
            $tabela->dropColumn('cargo');
        });

        Schema::table('departamentos', function (Blueprint $tabela): void {
            $tabela->dropColumn([
                'exibir_no_site', 'site_rotulo', 'site_publico', 'site_lema',
                'site_horario', 'site_descricao', 'site_imagem', 'site_ordem',
            ]);
        });
    }
};
