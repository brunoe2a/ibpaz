<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campos do IBPaz na tabela de usuarios.
 *
 * A FK de congregacao_id so e criada na Etapa 03, quando a tabela `congregacoes`
 * passa a existir — aqui a coluna ja nasce indexada para nao exigir rebuild depois.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('congregacao_id')->nullable()->after('email')->index();
            $table->boolean('ativo')->default(true)->after('congregacao_id')->index();
            $table->string('foto')->nullable()->after('ativo');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['congregacao_id']);
            $table->dropIndex(['ativo']);
            $table->dropColumn(['congregacao_id', 'ativo', 'foto', 'deleted_at']);
        });
    }
};
