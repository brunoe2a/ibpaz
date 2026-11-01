<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ebd_periodos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('nome');
            $table->date('inicio');
            $table->date('fim');
            $table->string('status', 10)->default('planejado');
            $table->timestamps();

            $table->index(['congregacao_id', 'status']);
        });

        Schema::create('ebd_classes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('nome');
            $table->unsignedTinyInteger('idade_minima')->nullable();
            $table->unsignedTinyInteger('idade_maxima')->nullable();
            $table->foreignId('setor_id')->nullable()->constrained('setores')->nullOnDelete();
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->boolean('ativa')->default(true);
            $table->timestamps();
        });

        Schema::create('ebd_classe_professores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classe_id')->constrained('ebd_classes')->cascadeOnDelete();
            $table->foreignId('periodo_id')->constrained('ebd_periodos')->cascadeOnDelete();
            $table->foreignId('membro_id')->constrained('membros')->cascadeOnDelete();
            $table->string('papel', 10)->default('titular');
            $table->timestamps();

            $table->unique(['classe_id', 'periodo_id', 'membro_id']);
        });

        Schema::create('ebd_matriculas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classe_id')->constrained('ebd_classes')->restrictOnDelete();
            $table->foreignId('periodo_id')->constrained('ebd_periodos')->restrictOnDelete();
            $table->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->foreignId('visitante_id')->nullable()->constrained('visitantes')->nullOnDelete();
            $table->foreignId('crianca_id')->nullable()->constrained('criancas')->nullOnDelete();
            $table->date('data');
            $table->string('status', 10)->default('ativa');
            // Preenchida so na ativa: e o que da unique "quando ativa" em MySQL e SQLite.
            $table->string('chave_ativa', 60)->nullable()->unique();
            $table->timestamps();

            $table->index(['classe_id', 'periodo_id', 'status']);
            $table->index('membro_id');
        });

        Schema::create('ebd_aulas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classe_id')->constrained('ebd_classes')->restrictOnDelete();
            $table->foreignId('periodo_id')->constrained('ebd_periodos')->restrictOnDelete();
            $table->date('data');
            $table->unsignedSmallInteger('licao_numero')->nullable();
            $table->string('tema')->nullable();
            $table->foreignId('professor_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->unsignedSmallInteger('visitantes_qtd')->default(0);
            $table->unsignedSmallInteger('biblias_qtd')->default(0);
            $table->unsignedSmallInteger('revistas_qtd')->default(0);
            $table->decimal('oferta', 12, 2)->default(0);
            $table->text('observacoes')->nullable();
            $table->foreignId('registrada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('contagem_id')->nullable()->constrained('contagens_culto')->nullOnDelete();
            $table->timestamps();

            $table->unique(['classe_id', 'data']);
        });

        Schema::create('ebd_presencas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('aula_id')->constrained('ebd_aulas')->cascadeOnDelete();
            $table->foreignId('matricula_id')->constrained('ebd_matriculas')->cascadeOnDelete();
            $table->string('status', 12);
            $table->timestamps();

            $table->unique(['aula_id', 'matricula_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ebd_presencas');
        Schema::dropIfExists('ebd_aulas');
        Schema::dropIfExists('ebd_matriculas');
        Schema::dropIfExists('ebd_classe_professores');
        Schema::dropIfExists('ebd_classes');
        Schema::dropIfExists('ebd_periodos');
    }
};
