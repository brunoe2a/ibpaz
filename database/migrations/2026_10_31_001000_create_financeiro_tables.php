<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contas_financeiras', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('nome');
            $table->string('tipo', 10);
            $table->string('banco')->nullable();
            $table->string('agencia', 20)->nullable();
            $table->string('numero', 30)->nullable();
            $table->decimal('saldo_inicial', 12, 2)->default(0);
            $table->date('data_saldo_inicial');
            $table->boolean('ativa')->default(true);
            $table->timestamps();
        });

        Schema::create('plano_contas', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->string('nome');
            $table->string('tipo', 10);
            $table->foreignId('pai_id')->nullable()->constrained('plano_contas')->restrictOnDelete();
            $table->boolean('aceita_lancamento')->default(true);
            $table->boolean('automatica')->default(false);
            $table->boolean('imobilizado')->default(false);
            $table->string('codigo_contabil', 30)->nullable();
            $table->boolean('ativa')->default(true);
            $table->timestamps();
        });

        Schema::create('fundos', function (Blueprint $table): void {
            $table->id();
            $table->string('nome');
            $table->string('descricao')->nullable();
            $table->decimal('saldo_inicial', 12, 2)->default(0);
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('lancamentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->foreignId('conta_id')->constrained('contas_financeiras')->restrictOnDelete();
            $table->foreignId('plano_conta_id')->nullable()->constrained('plano_contas')->restrictOnDelete();
            $table->foreignId('fundo_id')->nullable()->constrained('fundos')->restrictOnDelete();
            $table->foreignId('departamento_id')->nullable()->constrained('departamentos')->nullOnDelete();
            $table->string('tipo', 8);
            $table->decimal('valor', 12, 2);
            $table->date('data_competencia');
            $table->date('data_pagamento')->nullable();
            $table->string('status', 10)->default('realizado');
            $table->string('forma', 15)->nullable();
            $table->string('descricao');
            $table->string('documento', 60)->nullable();
            $table->string('origem_type', 120)->nullable();
            $table->unsignedBigInteger('origem_id')->nullable();
            $table->foreignId('estorno_de_id')->nullable()->constrained('lancamentos')->restrictOnDelete();
            $table->uuid('transferencia_id')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'data_competencia']);
            $table->index(['conta_id', 'status']);
            $table->index(['origem_type', 'origem_id']);
            $table->index('transferencia_id');
        });

        Schema::create('contribuicao_tipos', function (Blueprint $table): void {
            $table->id();
            $table->string('nome')->unique();
            $table->foreignId('plano_conta_id')->constrained('plano_contas')->restrictOnDelete();
            $table->foreignId('fundo_id')->nullable()->constrained('fundos')->nullOnDelete();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('contagens_culto', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->foreignId('programacao_id')->nullable()->constrained('programacoes')->nullOnDelete();
            $table->date('data');
            $table->foreignId('conta_id')->constrained('contas_financeiras')->restrictOnDelete();
            $table->string('status', 10)->default('aberta');
            $table->foreignId('contado_por_1')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('contado_por_2')->nullable()->constrained('users')->nullOnDelete();
            $table->text('observacoes')->nullable();
            $table->timestamps();
        });

        Schema::create('contagem_itens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contagem_id')->constrained('contagens_culto')->cascadeOnDelete();
            $table->foreignId('tipo_id')->constrained('contribuicao_tipos')->restrictOnDelete();
            $table->string('forma', 15);
            $table->decimal('valor', 12, 2);
            $table->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->foreignId('visitante_id')->nullable()->constrained('visitantes')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('contribuicoes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->foreignId('visitante_id')->nullable()->constrained('visitantes')->nullOnDelete();
            $table->foreignId('tipo_id')->constrained('contribuicao_tipos')->restrictOnDelete();
            $table->decimal('valor', 12, 2);
            $table->date('data');
            $table->string('forma', 15);
            $table->string('origem', 10);
            $table->foreignId('contagem_id')->nullable()->constrained('contagens_culto')->nullOnDelete();
            $table->foreignId('lancamento_id')->nullable()->constrained('lancamentos')->nullOnDelete();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('estornada_em')->nullable();
            $table->timestamps();

            $table->index(['congregacao_id', 'data']);
            $table->index(['membro_id', 'data']);
        });

        Schema::create('fechamentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->date('competencia');
            $table->json('saldo_final')->nullable();
            $table->foreignId('fechado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('fechado_em')->nullable();
            $table->foreignId('reaberto_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reaberto_em')->nullable();
            $table->string('motivo_reabertura')->nullable();
            $table->timestamps();

            $table->unique(['congregacao_id', 'competencia']);
        });

        Schema::create('financeiro_configuracoes', function (Blueprint $table): void {
            $table->id();
            $table->date('data_inicio');
            $table->json('contas_padrao')->nullable();
            $table->json('planos_por_categoria')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financeiro_configuracoes');
        Schema::dropIfExists('fechamentos');
        Schema::dropIfExists('contribuicoes');
        Schema::dropIfExists('contagem_itens');
        Schema::dropIfExists('contagens_culto');
        Schema::dropIfExists('contribuicao_tipos');
        Schema::dropIfExists('lancamentos');
        Schema::dropIfExists('fundos');
        Schema::dropIfExists('plano_contas');
        Schema::dropIfExists('contas_financeiras');
    }
};
