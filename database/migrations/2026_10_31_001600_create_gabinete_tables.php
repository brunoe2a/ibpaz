<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gabinete_disponibilidades', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pastor_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('dia_semana');
            $table->time('inicio');
            $table->time('fim');
            $table->unsignedSmallInteger('duracao_minutos')->default(60);
            $table->boolean('ativa')->default(true);
            $table->timestamps();
        });

        Schema::create('gabinete_bloqueios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pastor_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('inicio_em');
            $table->dateTime('fim_em');
            $table->timestamps();
        });

        Schema::create('gabinete_agendamentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->foreignId('pastor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('membro_id')->nullable()->constrained('membros')->cascadeOnDelete();
            $table->foreignId('visitante_id')->nullable()->constrained('visitantes')->cascadeOnDelete();
            $table->string('nome_livre')->nullable();
            $table->dateTime('inicio_em');
            $table->dateTime('fim_em');
            $table->string('tipo', 20)->default('gabinete');
            $table->string('status', 12)->default('solicitado');
            $table->text('categoria')->nullable();
            $table->foreignId('solicitado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('programacao_id')->nullable()->constrained('programacoes')->nullOnDelete();
            // Preenchida so enquanto o horario vale: segura a corrida no banco tambem.
            $table->string('chave_horario', 40)->nullable()->unique();
            $table->timestamps();

            $table->index(['pastor_id', 'inicio_em']);
        });

        Schema::create('gabinete_atendimentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agendamento_id')->nullable()->constrained('gabinete_agendamentos')->nullOnDelete();
            $table->foreignId('autor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('membro_id')->nullable()->constrained('membros')->cascadeOnDelete();
            $table->foreignId('visitante_id')->nullable()->constrained('visitantes')->cascadeOnDelete();
            $table->string('nome_livre')->nullable();
            $table->date('data');
            $table->string('tipo', 20)->default('gabinete');
            $table->boolean('compartilhado')->default(false);
            $table->boolean('responsavel_presente')->default(false);
            $table->text('resumo')->nullable();
            $table->text('encaminhamentos')->nullable();
            $table->timestamps();

            $table->index(['autor_id', 'data']);
        });

        Schema::create('gabinete_acompanhamentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('autor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('membro_id')->nullable()->constrained('membros')->cascadeOnDelete();
            $table->foreignId('visitante_id')->nullable()->constrained('visitantes')->cascadeOnDelete();
            $table->string('nome_livre')->nullable();
            $table->text('motivo')->nullable();
            $table->date('inicio');
            $table->date('fim')->nullable();
            $table->string('status', 10)->default('ativo');
            $table->date('proximo_contato_em')->nullable();
            $table->boolean('compartilhado')->default(false);
            $table->timestamps();

            $table->index(['autor_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gabinete_acompanhamentos');
        Schema::dropIfExists('gabinete_atendimentos');
        Schema::dropIfExists('gabinete_agendamentos');
        Schema::dropIfExists('gabinete_bloqueios');
        Schema::dropIfExists('gabinete_disponibilidades');
    }
};
