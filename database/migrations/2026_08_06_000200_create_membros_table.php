<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ficha de membro da IBPaz — digitalizacao do "MODELO FICHA DE MEMBRO".
 *
 * Quase tudo e nullable de proposito (minimizacao LGPD): a ficha pode ser
 * preenchida aos poucos e nao se obriga ninguem a informar dado sensivel para
 * conseguir se cadastrar. So `nome`, `sexo` e `congregacao_id` sao exigidos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membros', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->cascadeOnUpdate()->restrictOnDelete();

            // --------------------------------------------------- Identificacao
            $table->string('foto')->nullable();
            $table->string('status', 20)->default('ativo')->index();
            $table->string('forma_entrada', 20)->default('cadastro_inicial')->index();
            $table->date('data_recebimento')->nullable();

            // ------------------------------------------------- Dados pessoais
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

            // -------------------------------------------- Dados profissionais
            $table->string('ocupacao_principal')->nullable();
            $table->string('empresa')->nullable();
            $table->string('telefone_empresa', 11)->nullable();
            $table->string('endereco_empresa')->nullable();
            $table->string('escolaridade', 10)->nullable();
            $table->string('curso_formacao')->nullable();

            // ------------------------------------------------------- Batismo
            $table->date('batismo_data')->nullable();
            $table->string('batismo_igreja')->nullable();
            $table->string('batismo_cidade')->nullable();
            $table->string('batismo_estado', 2)->nullable();

            // ------------------------------------------------ Igreja anterior
            $table->string('igreja_anterior_nome')->nullable();
            $table->string('igreja_anterior_cidade')->nullable();
            $table->string('igreja_anterior_estado', 2)->nullable();

            // ----------------------------------------- Preferencias e talentos
            $table->string('preferencia_esporte')->nullable();
            $table->string('preferencia_comida')->nullable();
            $table->string('preferencia_leitura')->nullable();
            $table->text('talentos')->nullable();

            // -------------------------------------------------------- Familia
            $table->string('conjuge_nome')->nullable();
            $table->string('conjuge_escolaridade', 10)->nullable();
            $table->string('conjuge_profissao')->nullable();
            $table->string('conjuge_religiao')->nullable();
            $table->date('data_casamento')->nullable();

            // ------------------------------------------------ Vida na igreja
            $table->boolean('pertence_pg')->default(false);
            $table->string('pg_qual')->nullable();
            $table->text('motivo_escolha_ibpaz')->nullable();
            $table->text('observacoes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'status']);
            $table->index('data_nascimento');
        });

        Schema::create('membro_filhos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('membro_id')->constrained('membros')->cascadeOnDelete();
            $table->string('nome');
            $table->date('data_nascimento')->nullable();
            $table->timestamps();
        });

        // Rastreabilidade de status: quem virou inativo/transferido/falecido,
        // quando e por que. Sem isto, um `status` sozinho nao conta a historia.
        Schema::create('membro_historico_status', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('membro_id')->constrained('membros')->cascadeOnDelete();
            $table->string('status_anterior', 20)->nullable();
            $table->string('status_novo', 20);
            $table->date('data');
            $table->text('motivo')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['membro_id', 'data']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membro_historico_status');
        Schema::dropIfExists('membro_filhos');
        Schema::dropIfExists('membros');
    }
};
