<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('criancas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('nome');
            // Nulo so depois de anonimizada: a validacao exige.
            $table->date('data_nascimento')->nullable();
            $table->string('sexo', 1)->nullable();
            $table->string('foto')->nullable();
            // Dado de saude: criptografado no model.
            $table->text('alergias')->nullable();
            $table->text('medicamentos')->nullable();
            $table->text('necessidades_especiais')->nullable();
            $table->text('observacoes')->nullable();
            $table->boolean('autoriza_imagem')->default(false);
            $table->timestamp('consentimento_em')->nullable();
            $table->foreignId('consentimento_por')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('consentimento_responsavel_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'nome']);
        });

        Schema::create('crianca_responsaveis', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('crianca_id')->constrained('criancas')->cascadeOnDelete();
            $table->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->foreignId('visitante_id')->nullable()->constrained('visitantes')->nullOnDelete();
            $table->string('nome')->nullable();
            $table->string('telefone', 20)->nullable();
            $table->string('parentesco', 40)->nullable();
            $table->boolean('principal')->default(false);
            $table->boolean('pode_retirar')->default(false);
            $table->timestamps();

            $table->index('membro_id');
        });

        Schema::create('infantil_salas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('nome');
            $table->unsignedTinyInteger('idade_minima');
            $table->unsignedTinyInteger('idade_maxima');
            $table->unsignedSmallInteger('capacidade')->nullable();
            $table->foreignId('setor_id')->nullable()->constrained('setores')->nullOnDelete();
            $table->boolean('ativa')->default(true);
            $table->timestamps();
        });

        Schema::create('infantil_sessoes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->date('data');
            $table->foreignId('programacao_id')->nullable()->constrained('programacoes')->nullOnDelete();
            $table->string('status', 10)->default('aberta');
            $table->timestamps();

            $table->index(['congregacao_id', 'data']);
        });

        Schema::create('infantil_checkins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sessao_id')->constrained('infantil_sessoes')->cascadeOnDelete();
            $table->foreignId('crianca_id')->constrained('criancas')->restrictOnDelete();
            $table->foreignId('sala_id')->constrained('infantil_salas')->restrictOnDelete();
            $table->foreignId('responsavel_entrada_id')->nullable()->constrained('crianca_responsaveis')->nullOnDelete();
            $table->timestamp('checkin_em');
            $table->foreignId('checkin_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('codigo_retirada', 64);
            $table->unsignedTinyInteger('tentativas_codigo')->default(0);
            $table->boolean('sem_consentimento')->default(false);
            $table->timestamp('checkout_em')->nullable();
            $table->foreignId('checkout_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('retirado_por_id')->nullable()->constrained('crianca_responsaveis')->nullOnDelete();
            $table->string('retirada_excepcional_motivo')->nullable();
            $table->foreignId('retirada_excepcional_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['sessao_id', 'crianca_id']);
            $table->index(['sessao_id', 'checkout_em']);
        });

        Schema::create('infantil_chamados', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('checkin_id')->constrained('infantil_checkins')->cascadeOnDelete();
            $table->foreignId('responsavel_id')->nullable()->constrained('crianca_responsaveis')->nullOnDelete();
            $table->foreignId('chamado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('whatsapp_enviado')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('infantil_chamados');
        Schema::dropIfExists('infantil_checkins');
        Schema::dropIfExists('infantil_sessoes');
        Schema::dropIfExists('infantil_salas');
        Schema::dropIfExists('crianca_responsaveis');
        Schema::dropIfExists('criancas');
    }
};
