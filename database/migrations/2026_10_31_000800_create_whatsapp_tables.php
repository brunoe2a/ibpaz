<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_conexoes', function (Blueprint $table): void {
            $table->id();
            $table->string('nome');
            $table->foreignId('congregacao_id')->nullable()->constrained('congregacoes')->restrictOnDelete();
            $table->string('base_url');
            $table->text('api_key');
            $table->string('instancia', 80)->unique();
            $table->string('webhook_token_hash', 64)->nullable();
            $table->string('webhook_url')->nullable();
            $table->string('webhook_eventos')->nullable();
            $table->timestamp('webhook_configurado_em')->nullable();
            $table->string('estado', 20)->default('aguardando_qr');
            $table->string('numero', 20)->nullable();
            $table->timestamp('conectado_em')->nullable();
            $table->timestamp('desconectado_em')->nullable();
            $table->timestamp('ultimo_evento_em')->nullable();
            $table->timestamp('ultima_verificacao_em')->nullable();
            // Proximo horario livre: e o que espaca as mensagens de uma conexao.
            $table->timestamp('proximo_envio_em')->nullable();
            $table->boolean('padrao')->default(false);
            $table->boolean('ativa')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('whatsapp_mensagens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conexao_id')->constrained('whatsapp_conexoes')->cascadeOnDelete();
            $table->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->foreignId('visitante_id')->nullable()->constrained('visitantes')->nullOnDelete();
            $table->string('telefone', 20)->nullable();
            // So ate sair. Depois do envio a linha guarda o fato, nao a conversa.
            $table->text('texto')->nullable();
            $table->string('mensagem_externa_id', 120)->nullable()->index();
            $table->string('status', 20)->default('pendente');
            $table->string('erro', 500)->nullable();
            $table->string('origem_type', 120)->nullable();
            $table->unsignedBigInteger('origem_id')->nullable();
            $table->timestamp('agendada_para')->nullable();
            $table->timestamp('enviada_em')->nullable();
            $table->timestamps();

            $table->index(['conexao_id', 'status']);
            $table->index(['conexao_id', 'agendada_para']);
            $table->index(['origem_type', 'origem_id']);
        });

        Schema::table('campanhas', function (Blueprint $table): void {
            $table->foreignId('whatsapp_conexao_id')->nullable()->after('canal')
                ->constrained('whatsapp_conexoes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('campanhas', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('whatsapp_conexao_id');
        });

        Schema::dropIfExists('whatsapp_mensagens');
        Schema::dropIfExists('whatsapp_conexoes');
    }
};
