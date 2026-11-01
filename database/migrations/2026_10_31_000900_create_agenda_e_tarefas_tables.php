<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programacao_series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('titulo');
            $table->string('tipo', 15)->default('culto');
            $table->string('frequencia', 12);
            $table->unsignedTinyInteger('dia_semana');
            $table->unsignedTinyInteger('semana_do_mes')->nullable();
            $table->time('hora_inicio')->nullable();
            $table->time('hora_fim')->nullable();
            $table->string('local')->nullable();
            $table->foreignId('departamento_id')->nullable()->constrained('departamentos')->nullOnDelete();
            $table->foreignId('setor_id')->nullable()->constrained('setores')->nullOnDelete();
            $table->date('inicio');
            $table->date('fim')->nullable();
            $table->boolean('ativa')->default(true);
            $table->timestamps();
        });

        Schema::table('programacoes', function (Blueprint $table): void {
            $table->foreignId('serie_id')->nullable()->after('evento_id')
                ->constrained('programacao_series')->nullOnDelete();
            $table->boolean('editada_manualmente')->default(false)->after('serie_id');
            $table->foreignId('setor_id')->nullable()->after('local')->constrained('setores')->nullOnDelete();
            $table->string('visibilidade', 12)->default('publica')->after('setor_id');

            $table->index(['setor_id', 'data_inicio']);
        });

        Schema::create('programacao_responsaveis', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('programacao_id')->constrained('programacoes')->cascadeOnDelete();
            $table->string('funcao', 12);
            $table->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->foreignId('departamento_id')->nullable()->constrained('departamentos')->nullOnDelete();
            $table->string('nome_livre')->nullable();
            $table->timestamps();
        });

        Schema::create('tarefa_series', function (Blueprint $table): void {
            $table->id();
            $table->string('frequencia', 10);
            $table->timestamps();
        });

        Schema::create('tarefas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('titulo');
            $table->text('descricao')->nullable();
            $table->string('tipo', 15)->default('administrativa');
            $table->string('status', 15)->default('a_fazer');
            $table->string('prioridade', 8)->default('media');
            $table->date('prazo')->nullable();
            $table->foreignId('responsavel_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('departamento_id')->nullable()->constrained('departamentos')->nullOnDelete();
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('concluida_em')->nullable();
            $table->string('origem_type', 120)->nullable();
            $table->unsignedBigInteger('origem_id')->nullable();
            $table->foreignId('serie_id')->nullable()->constrained('tarefa_series')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'status']);
            $table->index(['responsavel_id', 'status']);
            $table->index(['status', 'prazo']);
        });

        Schema::create('tarefa_itens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tarefa_id')->constrained('tarefas')->cascadeOnDelete();
            $table->string('descricao');
            $table->boolean('feito')->default(false);
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->timestamps();
        });

        Schema::create('tarefa_comentarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tarefa_id')->constrained('tarefas')->cascadeOnDelete();
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('texto');
            $table->timestamps();
        });

        Schema::create('tarefa_anexos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tarefa_id')->constrained('tarefas')->cascadeOnDelete();
            $table->string('caminho');
            $table->string('nome_original');
            $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('tarefa_movimentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tarefa_id')->constrained('tarefas')->cascadeOnDelete();
            $table->string('status_anterior', 15)->nullable();
            $table->string('status_novo', 15);
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tarefa_movimentos');
        Schema::dropIfExists('tarefa_anexos');
        Schema::dropIfExists('tarefa_comentarios');
        Schema::dropIfExists('tarefa_itens');
        Schema::dropIfExists('tarefas');
        Schema::dropIfExists('tarefa_series');
        Schema::dropIfExists('programacao_responsaveis');

        Schema::table('programacoes', function (Blueprint $table): void {
            $table->dropIndex(['setor_id', 'data_inicio']);
            $table->dropConstrainedForeignId('serie_id');
            $table->dropConstrainedForeignId('setor_id');
            $table->dropColumn(['editada_manualmente', 'visibilidade']);
        });

        Schema::dropIfExists('programacao_series');
    }
};
