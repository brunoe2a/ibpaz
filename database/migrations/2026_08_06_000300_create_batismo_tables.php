<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Entrada de novos membros pelo batismo — "FICHA DE BATISMO" + aulas e chamada.
 *
 * A ficha de batismo repete os blocos da ficha de membro (dados pessoais,
 * profissionais, familia) porque o papel e assim: o candidato preenche tudo de
 * novo. Ao ser batizado, esses campos sao copiados para `membros` sem
 * redigitacao — ver App\Services\RegistrarBatismo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('turmas_batismo', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('nome');
            $table->date('data_inicio')->nullable();
            $table->date('data_fim')->nullable();
            $table->string('professor')->nullable();
            $table->string('status', 15)->default('aberta')->index();
            $table->text('observacoes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'status']);
        });

        Schema::create('candidatos_batismo', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->foreignId('turma_batismo_id')->nullable()->constrained('turmas_batismo')->nullOnDelete();
            // Preenchido quando o candidato vira membro — o vinculo evita que o
            // mesmo batismo gere duas fichas de membro.
            $table->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();

            $table->string('status', 15)->default('inscrito')->index();

            // ---------------------------------------------- Dados pessoais
            $table->string('nome')->index();
            $table->string('sexo', 1);
            $table->string('estado_civil', 15)->nullable();
            $table->date('data_nascimento')->nullable();
            $table->string('natural_de')->nullable();
            $table->string('nome_pai')->nullable();
            $table->string('nome_mae')->nullable();
            $table->string('endereco')->nullable();
            $table->string('bairro')->nullable();
            $table->string('cep', 8)->nullable();
            $table->string('telefone_residencial', 11)->nullable();
            $table->string('celular', 11)->nullable();
            $table->string('email')->nullable();

            // ----------------------------------------- Dados profissionais
            $table->string('ocupacao_principal')->nullable();
            $table->string('empresa')->nullable();
            $table->string('telefone_empresa', 11)->nullable();
            $table->string('endereco_empresa')->nullable();
            $table->string('escolaridade', 10)->nullable();
            $table->string('curso_formacao')->nullable();

            // ------------------------------------------- Dons e talentos
            $table->text('talentos')->nullable();

            // ------------------------------------------------- Familia
            $table->string('conjuge_nome')->nullable();
            $table->string('conjuge_escolaridade', 10)->nullable();
            $table->string('conjuge_profissao')->nullable();
            $table->string('conjuge_religiao')->nullable();
            $table->date('data_casamento')->nullable();

            // -------------------------------------------------- Responda
            $table->boolean('pertence_pg')->default(false);
            $table->string('pg_qual')->nullable();
            $table->text('motivo_escolha_ibpaz')->nullable();
            // Campo proprio da ficha de batismo: "Deseja se tornar membro?"
            $table->boolean('deseja_ser_membro')->default(true);

            // -------------------------------------------------- Batismo
            $table->string('batismo_local')->nullable();
            $table->date('batismo_data')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'status']);
        });

        Schema::create('candidato_batismo_filhos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidato_batismo_id')->constrained('candidatos_batismo')->cascadeOnDelete();
            $table->string('nome');
            $table->date('data_nascimento')->nullable();
            $table->timestamps();
        });

        Schema::create('aulas_batismo', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('turma_batismo_id')->constrained('turmas_batismo')->cascadeOnDelete();
            $table->date('data');
            $table->string('tema');
            $table->timestamps();

            $table->index(['turma_batismo_id', 'data']);
        });

        Schema::create('presencas_aula_batismo', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('aula_batismo_id')->constrained('aulas_batismo')->cascadeOnDelete();
            $table->foreignId('candidato_batismo_id')->constrained('candidatos_batismo')->cascadeOnDelete();
            $table->boolean('presente')->default(false);
            $table->timestamps();

            // Uma linha por aula x candidato — a chamada e idempotente.
            $table->unique(['aula_batismo_id', 'candidato_batismo_id'], 'presenca_unica');
        });

        // Transferencias de saida: o membro sai da IBPaz para outra igreja.
        Schema::create('transferencias_saida', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('membro_id')->constrained('membros')->cascadeOnDelete();
            $table->string('igreja_destino');
            $table->string('cidade_destino')->nullable();
            $table->string('estado_destino', 2)->nullable();
            $table->date('data');
            $table->text('observacoes')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('data');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transferencias_saida');
        Schema::dropIfExists('presencas_aula_batismo');
        Schema::dropIfExists('aulas_batismo');
        Schema::dropIfExists('candidato_batismo_filhos');
        Schema::dropIfExists('candidatos_batismo');
        Schema::dropIfExists('turmas_batismo');
    }
};
