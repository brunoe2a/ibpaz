<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pg_redes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('nome');
            $table->foreignId('coordenador_membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('pg_regioes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rede_id')->constrained('pg_redes')->restrictOnDelete();
            $table->string('nome');
            $table->foreignId('supervisor_membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->boolean('ativa')->default(true);
            $table->timestamps();
        });

        Schema::create('pequenos_grupos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->foreignId('regiao_id')->nullable()->constrained('pg_regioes')->nullOnDelete();
            $table->string('nome');
            $table->foreignId('anfitriao_membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->string('endereco')->nullable();
            $table->string('bairro')->nullable();
            $table->string('cidade')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->unsignedTinyInteger('dia_semana')->nullable();
            $table->time('horario')->nullable();
            $table->string('publico', 10)->default('geral');
            $table->string('status', 12)->default('ativo');
            $table->date('inicio_em');
            $table->date('encerrado_em')->nullable();
            $table->foreignId('origem_pg_id')->nullable()->constrained('pequenos_grupos')->nullOnDelete();
            $table->date('multiplicado_em')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'status']);
        });

        Schema::create('pg_lideres', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pequeno_grupo_id')->constrained('pequenos_grupos')->cascadeOnDelete();
            $table->foreignId('membro_id')->constrained('membros')->restrictOnDelete();
            $table->string('papel', 12);
            $table->date('inicio');
            $table->date('fim')->nullable();
            $table->timestamps();

            $table->index(['membro_id', 'fim']);
        });

        Schema::create('pg_participantes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pequeno_grupo_id')->constrained('pequenos_grupos')->cascadeOnDelete();
            $table->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->foreignId('visitante_id')->nullable()->constrained('visitantes')->nullOnDelete();
            $table->date('entrada');
            $table->date('saida')->nullable();
            $table->string('observacoes')->nullable();
            $table->timestamps();

            $table->index(['pequeno_grupo_id', 'saida']);
        });

        Schema::create('pg_temas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->date('data');
            $table->string('titulo');
            $table->string('material_pdf')->nullable();
            $table->string('material_antes')->nullable();
            $table->string('material_depois')->nullable();
            $table->timestamps();

            $table->index(['congregacao_id', 'data']);
        });

        Schema::create('pg_reunioes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pequeno_grupo_id')->constrained('pequenos_grupos')->cascadeOnDelete();
            $table->date('data');
            $table->boolean('realizada')->default(true);
            $table->string('motivo_nao_realizada')->nullable();
            $table->foreignId('tema_id')->nullable()->constrained('pg_temas')->nullOnDelete();
            $table->string('tema_livre')->nullable();
            $table->unsignedSmallInteger('crentes_maiores_12')->default(0);
            $table->unsignedSmallInteger('crentes_menores_12')->default(0);
            $table->unsignedSmallInteger('nao_crentes_maiores_12')->default(0);
            $table->unsignedSmallInteger('nao_crentes_menores_12')->default(0);
            $table->unsignedInteger('total')->default(0);
            $table->text('obs_presenca')->nullable();
            $table->text('obs_licao')->nullable();
            $table->text('pedidos_oracao')->nullable();
            $table->foreignId('lancado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('importado_do_legado')->default(false);
            $table->timestamps();

            $table->unique(['pequeno_grupo_id', 'data']);
            $table->index('data');
        });

        Schema::create('pg_presencas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reuniao_id')->constrained('pg_reunioes')->cascadeOnDelete();
            $table->foreignId('participante_id')->constrained('pg_participantes')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['reuniao_id', 'participante_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pg_presencas');
        Schema::dropIfExists('pg_reunioes');
        Schema::dropIfExists('pg_temas');
        Schema::dropIfExists('pg_participantes');
        Schema::dropIfExists('pg_lideres');
        Schema::dropIfExists('pequenos_grupos');
        Schema::dropIfExists('pg_regioes');
        Schema::dropIfExists('pg_redes');
    }
};
