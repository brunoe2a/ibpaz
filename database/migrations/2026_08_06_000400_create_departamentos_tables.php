<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Departamentos da IBPaz, suas liderancas e os participantes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departamentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('nome');
            $table->text('descricao')->nullable();
            $table->boolean('ativo')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'ativo']);
            $table->index('nome');
        });

        // N lideres por departamento. `lider_nome_livre` existe porque muita
        // lideranca ainda nao tem ficha de membro cadastrada — melhor guardar o
        // nome agora e migrar depois do que perder a informacao.
        Schema::create('departamento_lideres', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('departamento_id')->constrained('departamentos')->cascadeOnDelete();
            $table->foreignId('membro_id')->nullable()->constrained('membros')->cascadeOnDelete();
            $table->string('lider_nome_livre')->nullable();
            $table->timestamps();

            $table->index(['departamento_id', 'membro_id']);
        });

        // O vinculo nunca e apagado: sair preenche `data_saida`. O historico de
        // quem passou pelo departamento e parte do valor do cadastro.
        Schema::create('departamento_participantes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('departamento_id')->constrained('departamentos')->cascadeOnDelete();
            $table->foreignId('membro_id')->constrained('membros')->cascadeOnDelete();
            $table->date('data_entrada');
            $table->date('data_saida')->nullable();
            $table->string('funcao')->nullable();
            $table->timestamps();

            $table->index(['departamento_id', 'data_saida']);
            $table->index(['membro_id', 'data_saida']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('departamento_participantes');
        Schema::dropIfExists('departamento_lideres');
        Schema::dropIfExists('departamentos');
    }
};
