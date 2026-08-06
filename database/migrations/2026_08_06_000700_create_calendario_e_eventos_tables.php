<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calendario anual e eventos completos.
 */
return new class extends Migration
{
    public function up(): void
    {
        // -------------------------------------------------------- Eventos
        Schema::create('eventos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('nome');
            $table->date('data_inicio');
            $table->date('data_fim');
            $table->string('local')->nullable();
            $table->foreignId('departamento_id')->nullable()->constrained('departamentos')->nullOnDelete();
            $table->text('descricao')->nullable();
            $table->string('status', 20)->default('planejamento')->index();
            // 0 = gratuito. Nullable seria "nao sei", que nao existe aqui.
            $table->decimal('valor_inscricao', 10, 2)->default(0);
            $table->unsignedInteger('vagas')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'status']);
            $table->index('data_inicio');
        });

        // -------------------------------------------- Calendario (programacao)
        Schema::create('programacoes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('titulo');
            $table->string('tipo', 15)->default('culto')->index();
            $table->date('data_inicio');
            $table->date('data_fim')->nullable();
            $table->time('hora_inicio')->nullable();
            $table->time('hora_fim')->nullable();
            $table->string('local')->nullable();
            $table->foreignId('departamento_id')->nullable()->constrained('departamentos')->nullOnDelete();
            // Programacao ligada a um evento aparece no calendario automaticamente
            // e some junto quando o evento e removido.
            $table->foreignId('evento_id')->nullable()->constrained('eventos')->cascadeOnDelete();
            $table->text('descricao')->nullable();
            $table->string('cor', 7)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'data_inicio']);
        });

        // ----------------------------------------------------- Aba: inscricoes
        Schema::create('evento_inscricoes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evento_id')->constrained('eventos')->cascadeOnDelete();
            // Membro OU visitante (nome/telefone livres) — o evento e da igreja,
            // mas nem todo inscrito e membro.
            $table->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->string('nome_visitante')->nullable();
            $table->string('telefone_visitante', 11)->nullable();
            $table->date('data_inscricao');
            $table->decimal('valor_pago', 10, 2)->default(0);
            $table->string('forma_pagamento', 30)->nullable();
            $table->string('status', 12)->default('pendente')->index();
            $table->text('observacoes')->nullable();
            $table->timestamps();

            $table->index(['evento_id', 'status']);
        });

        // ------------------------------------------------------ Aba: presenca
        Schema::create('evento_presencas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evento_id')->constrained('eventos')->cascadeOnDelete();
            $table->foreignId('evento_inscricao_id')->nullable()->constrained('evento_inscricoes')->cascadeOnDelete();
            // Nome avulso para quem apareceu sem inscricao.
            $table->string('nome_avulso')->nullable();
            $table->date('data');
            $table->boolean('presente')->default(false);
            $table->timestamps();

            $table->index(['evento_id', 'data']);
        });

        // ---------------------------------------------------- Aba: financeiro
        Schema::create('evento_movimentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evento_id')->constrained('eventos')->cascadeOnDelete();
            $table->string('tipo', 10);
            $table->string('categoria', 15);
            $table->string('descricao');
            $table->decimal('valor', 10, 2);
            $table->date('data');
            // Aponta para a origem quando o lancamento e automatico — e o que
            // permite estornar sem caçar o movimento pelo texto.
            $table->nullableMorphs('origem');
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['evento_id', 'tipo']);
        });

        // ------------------------------------------------------ Aba: cardapio
        Schema::create('evento_cardapios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evento_id')->constrained('eventos')->cascadeOnDelete();
            $table->date('data')->nullable();
            $table->string('refeicao');
            $table->text('descricao')->nullable();
            $table->timestamps();
        });

        // ------------------------------------------------ Aba: lista de compras
        Schema::create('evento_compras', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evento_id')->constrained('eventos')->cascadeOnDelete();
            $table->string('item');
            $table->decimal('quantidade', 10, 2)->default(1);
            $table->string('unidade', 20)->nullable();
            $table->decimal('valor_previsto', 10, 2)->nullable();
            $table->decimal('valor_pago', 10, 2)->nullable();
            $table->boolean('comprado')->default(false)->index();
            $table->string('responsavel')->nullable();
            $table->timestamps();

            $table->index('evento_id');
        });

        // ------------------------------------------------------- Aba: cantina
        Schema::create('evento_cantina_itens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evento_id')->constrained('eventos')->cascadeOnDelete();
            $table->string('produto');
            $table->decimal('preco_venda', 10, 2)->default(0);
            $table->unsignedInteger('quantidade_vendida')->default(0);
            $table->timestamps();

            $table->index('evento_id');
        });

        // ------------------------------------------ Aba: decoracao e equipes
        Schema::create('evento_equipes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evento_id')->constrained('eventos')->cascadeOnDelete();
            $table->string('area');
            $table->text('observacoes')->nullable();
            $table->timestamps();
        });

        Schema::create('evento_equipe_membros', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evento_equipe_id')->constrained('evento_equipes')->cascadeOnDelete();
            $table->foreignId('membro_id')->constrained('membros')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['evento_equipe_id', 'membro_id'], 'membro_unico_na_equipe');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evento_equipe_membros');
        Schema::dropIfExists('evento_equipes');
        Schema::dropIfExists('evento_cantina_itens');
        Schema::dropIfExists('evento_compras');
        Schema::dropIfExists('evento_cardapios');
        Schema::dropIfExists('evento_movimentos');
        Schema::dropIfExists('evento_presencas');
        Schema::dropIfExists('evento_inscricoes');
        Schema::dropIfExists('programacoes');
        Schema::dropIfExists('eventos');
    }
};
