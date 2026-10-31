<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eventos', function (Blueprint $table): void {
            $table->boolean('inscricao_publica')->default(false)->after('vagas');
            $table->string('publico_inscricao', 12)->default('todos')->after('inscricao_publica');
            $table->string('slug')->nullable()->unique()->after('publico_inscricao');
        });

        Schema::table('evento_inscricoes', function (Blueprint $table): void {
            // Só a inscrição feita pelo link público tem token.
            $table->string('token', 48)->nullable()->unique()->after('observacoes');
            $table->string('email')->nullable()->after('token');
            // HMAC de CPF + nascimento: barra a inscrição repetida sem guardar o CPF.
            $table->string('documento_hash', 64)->nullable()->after('email');
            $table->timestamp('consentimento_em')->nullable()->after('documento_hash');
            $table->string('consentimento_ip', 45)->nullable()->after('consentimento_em');
            $table->timestamp('pagamento_expira_em')->nullable()->after('consentimento_ip');

            $table->index(['evento_id', 'documento_hash']);
            $table->index(['status', 'pagamento_expira_em']);
        });

        Schema::create('evento_pagamentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evento_inscricao_id')->constrained('evento_inscricoes')->restrictOnDelete();
            $table->string('gateway', 20)->default('mercadopago');
            $table->string('gateway_id')->nullable()->unique();
            $table->string('status', 12)->default('aguardando')->index();
            $table->decimal('valor', 10, 2);
            $table->string('url_pagamento', 500)->nullable();
            $table->timestamp('pago_em')->nullable();
            // Dinheiro recebido que o sistema não pôde conciliar sozinho.
            $table->boolean('requer_revisao')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evento_pagamentos');

        Schema::table('evento_inscricoes', function (Blueprint $table): void {
            $table->dropIndex(['evento_id', 'documento_hash']);
            $table->dropIndex(['status', 'pagamento_expira_em']);
            $table->dropUnique(['token']);
            $table->dropColumn([
                'token', 'email', 'documento_hash', 'consentimento_em',
                'consentimento_ip', 'pagamento_expira_em',
            ]);
        });

        Schema::table('eventos', function (Blueprint $table): void {
            $table->dropUnique(['slug']);
            $table->dropColumn(['inscricao_publica', 'publico_inscricao', 'slug']);
        });
    }
};
