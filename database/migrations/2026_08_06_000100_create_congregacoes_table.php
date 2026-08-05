<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('congregacoes', function (Blueprint $table): void {
            $table->id();
            $table->string('nome');
            // sede | filial — a regra de "so uma sede" e da aplicacao (Form
            // Request + service), porque MySQL nao tem indice unico parcial.
            $table->string('tipo', 10)->default('filial')->index();

            $table->string('endereco')->nullable();
            $table->string('bairro')->nullable();
            $table->string('cidade')->nullable();
            $table->string('estado', 2)->nullable();
            $table->string('cep', 8)->nullable();

            $table->string('telefone', 11)->nullable();
            $table->string('email')->nullable();

            $table->string('pastor_responsavel')->nullable();
            $table->date('data_fundacao')->nullable();
            $table->boolean('ativa')->default(true)->index();

            $table->timestamps();
            $table->softDeletes();

            $table->index('nome');
            $table->index('cidade');
        });

        // A coluna nasceu na Etapa 02 sem FK porque esta tabela ainda nao existia.
        Schema::table('users', function (Blueprint $table): void {
            $table->foreign('congregacao_id')
                ->references('id')
                ->on('congregacoes')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['congregacao_id']);
        });

        Schema::dropIfExists('congregacoes');
    }
};
