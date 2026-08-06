<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Escala de refeicoes da cozinha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('escalas_refeicao', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();

            // A data completa (e nao "domingo") fica guardada: hoje a igreja so
            // serve no domingo, mas um almoco de sabado entra sem migration.
            $table->date('data');
            $table->string('turno', 10);

            // Responsavel pode ser um departamento (Cozinha, Dejoca...) e/ou um
            // membro especifico — na pratica a igreja usa os dois.
            $table->foreignId('departamento_id')->nullable()->constrained('departamentos')->nullOnDelete();
            $table->foreignId('membro_responsavel_id')->nullable()->constrained('membros')->nullOnDelete();

            $table->text('cardapio')->nullable();
            $table->text('observacoes')->nullable();
            $table->string('status', 12)->default('planejada')->index();

            $table->timestamps();
            $table->softDeletes();

            // Uma escala por congregacao + data + turno.
            $table->unique(['congregacao_id', 'data', 'turno'], 'escala_unica_por_turno');
            $table->index('data');
        });

        Schema::create('escala_refeicao_equipe', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('escala_refeicao_id')->constrained('escalas_refeicao')->cascadeOnDelete();
            $table->foreignId('membro_id')->constrained('membros')->cascadeOnDelete();
            $table->string('funcao')->nullable();
            $table->timestamps();

            $table->unique(['escala_refeicao_id', 'membro_id'], 'membro_unico_na_escala');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('escala_refeicao_equipe');
        Schema::dropIfExists('escalas_refeicao');
    }
};
