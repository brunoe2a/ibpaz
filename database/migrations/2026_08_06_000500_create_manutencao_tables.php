<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manutencao do patrimonio: setores fisicos e chamados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('nome');
            $table->boolean('ativo')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'ativo']);
        });

        Schema::create('chamados_manutencao', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->foreignId('setor_id')->constrained('setores')->restrictOnDelete();

            $table->string('titulo');
            $table->text('descricao')->nullable();
            $table->string('prioridade', 10)->default('media')->index();
            $table->string('status', 15)->default('aberto')->index();

            $table->foreignId('aberto_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('responsavel_id')->nullable()->constrained('users')->nullOnDelete();

            $table->date('data_abertura');
            $table->date('data_prevista')->nullable();
            $table->date('data_conclusao')->nullable();

            $table->decimal('custo', 10, 2)->nullable();
            $table->text('observacoes_conclusao')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'status']);
            $table->index(['setor_id', 'status']);
            $table->index('data_abertura');
        });

        // Fotos do antes e do depois. Sem elas, "concluido" e so uma palavra.
        Schema::create('chamado_anexos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chamado_manutencao_id')->constrained('chamados_manutencao')->cascadeOnDelete();
            $table->string('caminho');
            $table->string('nome_original')->nullable();
            $table->string('momento', 10)->default('antes')->index();
            $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Linha do tempo do chamado — cada mudanca de status vira uma linha.
        Schema::create('chamado_movimentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chamado_manutencao_id')->constrained('chamados_manutencao')->cascadeOnDelete();
            $table->string('status_anterior', 15)->nullable();
            $table->string('status_novo', 15);
            $table->text('observacao')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('chamado_manutencao_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chamado_movimentos');
        Schema::dropIfExists('chamado_anexos');
        Schema::dropIfExists('chamados_manutencao');
        Schema::dropIfExists('setores');
    }
};
