<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contribuicao_pagamentos', function (Blueprint $table): void {
            $table->id();
            $table->string('token', 48)->unique();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->foreignId('visitante_id')->nullable()->constrained('visitantes')->nullOnDelete();
            $table->foreignId('tipo_id')->constrained('contribuicao_tipos')->restrictOnDelete();
            $table->decimal('valor', 12, 2);
            $table->string('metodo', 6);
            $table->string('canal', 7);
            $table->string('status', 10)->default('aguardando');
            $table->string('gateway_id')->nullable()->index();
            $table->timestamp('ordem_criada_em')->nullable();
            $table->text('pix_copia_e_cola')->nullable();
            $table->longText('pix_qr_base64')->nullable();
            $table->boolean('conferir')->default(false);
            $table->string('nome_informado')->nullable();
            $table->string('email')->nullable();
            $table->timestamp('pago_em')->nullable();
            $table->foreignId('contribuicao_id')->nullable()->constrained('contribuicoes')->nullOnDelete();
            $table->timestamp('consentimento_em')->nullable();
            $table->string('consentimento_ip', 45)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('conferir');
        });

        Schema::create('contribuicao_configuracoes', function (Blueprint $table): void {
            $table->id();
            $table->decimal('valor_minimo', 12, 2)->default(5);
            $table->decimal('valor_maximo', 12, 2)->default(5000);
            $table->json('tipos_online')->nullable();
            $table->text('texto')->nullable();
            $table->boolean('cartao_publico')->default(true);
            $table->unsignedSmallInteger('recusas_por_hora')->default(10);
            $table->timestamps();
        });

        Schema::table('membros', function (Blueprint $table): void {
            $table->boolean('lembrete_contribuicao')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('membros', fn (Blueprint $table) => $table->dropColumn('lembrete_contribuicao'));
        Schema::dropIfExists('contribuicao_configuracoes');
        Schema::dropIfExists('contribuicao_pagamentos');
    }
};
