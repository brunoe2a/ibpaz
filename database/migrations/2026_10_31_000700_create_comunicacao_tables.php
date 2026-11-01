<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campanhas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->nullable()->constrained('congregacoes')->restrictOnDelete();
            $table->string('canal', 10)->default('email');
            $table->string('assunto');
            $table->longText('corpo');
            $table->json('publico');
            $table->string('status', 10)->default('rascunho');
            $table->timestamp('agendada_para')->nullable();
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('iniciada_em')->nullable();
            $table->timestamp('concluida_em')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'agendada_para']);
        });

        Schema::create('campanha_destinatarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campanha_id')->constrained('campanhas')->cascadeOnDelete();
            $table->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->foreignId('visitante_id')->nullable()->constrained('visitantes')->nullOnDelete();
            $table->string('nome');
            // Foto do momento do envio: a ficha pode mudar depois.
            $table->string('endereco')->nullable();
            $table->string('status', 10)->default('pendente');
            $table->string('motivo', 20)->nullable();
            $table->timestamp('enviado_em')->nullable();
            $table->string('erro', 500)->nullable();
            $table->timestamps();

            // Rodar a campanha de novo nao cria segunda linha para ninguem.
            $table->unique(['campanha_id', 'membro_id']);
            $table->unique(['campanha_id', 'visitante_id']);
            $table->index(['campanha_id', 'status']);
        });

        Schema::create('recados', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->nullable()->constrained('congregacoes')->restrictOnDelete();
            $table->string('titulo');
            $table->text('corpo');
            $table->json('publico')->nullable();
            $table->timestamp('inicio_em');
            $table->timestamp('fim_em')->nullable();
            $table->boolean('fixado')->default(false);
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['inicio_em', 'fim_em']);
        });

        Schema::create('recado_leituras', function (Blueprint $table): void {
            $table->foreignId('recado_id')->constrained('recados')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('lido_em');

            $table->primary(['recado_id', 'user_id']);
        });

        Schema::create('lembretes_enviados', function (Blueprint $table): void {
            $table->id();
            $table->string('tipo', 40);
            $table->string('referencia_type', 120);
            $table->unsignedBigInteger('referencia_id');
            $table->string('destinatario', 191);
            $table->string('canal', 10);
            $table->timestamp('enviado_em');

            // E o unique que impede duas execucoes de mandar o mesmo lembrete.
            $table->unique(
                ['tipo', 'referencia_type', 'referencia_id', 'destinatario', 'canal'],
                'lembretes_enviados_unico',
            );
        });

        Schema::create('comunicacao_configuracoes', function (Blueprint $table): void {
            $table->string('chave', 60)->primary();
            $table->json('valor');
            $table->timestamps();
        });

        Schema::create('parabens_enviados', function (Blueprint $table): void {
            $table->foreignId('membro_id')->constrained('membros')->cascadeOnDelete();
            $table->unsignedSmallInteger('ano');
            $table->timestamp('enviado_em');

            $table->primary(['membro_id', 'ano']);
        });

        foreach (['membros', 'visitantes'] as $tabela) {
            Schema::table($tabela, function (Blueprint $table): void {
                $table->timestamp('email_optout_em')->nullable();
                $table->timestamp('whatsapp_optout_em')->nullable();
            });
        }

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');

        foreach (['membros', 'visitantes'] as $tabela) {
            Schema::table($tabela, function (Blueprint $table): void {
                $table->dropColumn(['email_optout_em', 'whatsapp_optout_em']);
            });
        }

        Schema::dropIfExists('parabens_enviados');
        Schema::dropIfExists('comunicacao_configuracoes');
        Schema::dropIfExists('lembretes_enviados');
        Schema::dropIfExists('recado_leituras');
        Schema::dropIfExists('recados');
        Schema::dropIfExists('campanha_destinatarios');
        Schema::dropIfExists('campanhas');
    }
};
