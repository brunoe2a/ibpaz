<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fila de propostas de ficha, esperando aprovacao.
 *
 * Espelha `candidatos_batismo`, que ja resolve o mesmo problema para o
 * batismo: uma tabela de staging com `membro_id` nullable, `status`, e as
 * colunas da ficha vindas do trait `CamposDaFicha`.
 *
 * Uma linha aqui e uma **proposta**, nao uma ficha:
 * - `membro_id` nulo  -> proposta de ficha nova
 * - `membro_id` cheio -> proposta de atualizacao de ficha existente
 *
 * A ficha viva nunca e tocada antes da aprovacao — e o que permite a tela de
 * revisao mostrar valor atual e valor proposto lado a lado.
 *
 * `sexo` e nullable aqui (e obrigatorio em `candidatos_batismo`) porque e da
 * natureza do staging segurar ficha incompleta: as planilhas do sistema antigo
 * nao trazem o campo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pre_cadastros', function (Blueprint $tabela): void {
            $tabela->id();

            // ------------------------------------------------------ Controle
            $tabela->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $tabela->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $tabela->string('origem', 20)->index();
            $tabela->string('origem_referencia', 40)->nullable();
            $tabela->string('status', 15)->default('pendente')->index();

            // Vale o CPF enquanto a proposta esta pendente e vira NULL quando
            // ela e aprovada ou recusada. E a garantia **no banco** de que
            // ninguem acumula duas propostas abertas para a mesma pessoa, sem
            // impedir que o historico guarde varias resolvidas — indice unico
            // aceita NULL repetido. Um `updateOrCreate` na aplicacao sozinho
            // perderia a corrida entre dois envios simultaneos.
            $tabela->char('cpf_pendente', 11)->nullable()->unique();

            $tabela->string('foto')->nullable();
            $tabela->timestamp('consentimento_em')->nullable();
            $tabela->string('consentimento_ip', 45)->nullable();
            $tabela->foreignId('revisado_por')->nullable()->constrained('users')->nullOnDelete();
            $tabela->timestamp('revisado_em')->nullable();
            $tabela->text('motivo_recusa')->nullable();

            // ------------------------------------------------ Dados pessoais
            $tabela->string('nome')->index();
            $tabela->char('cpf', 11)->nullable()->index();
            $tabela->string('cargo', 15)->nullable();
            $tabela->string('sexo', 1)->nullable();
            $tabela->string('estado_civil', 15)->nullable();
            $tabela->date('data_nascimento')->nullable();
            $tabela->string('natural_de')->nullable();
            $tabela->string('nome_pai')->nullable();
            $tabela->string('nome_mae')->nullable();
            $tabela->string('endereco')->nullable();
            $tabela->string('bairro')->nullable();
            $tabela->string('cidade')->nullable();
            $tabela->string('estado', 2)->nullable();
            $tabela->string('cep', 8)->nullable();
            $tabela->string('telefone_residencial', 11)->nullable();
            $tabela->string('celular', 11)->nullable();
            $tabela->string('email')->nullable();

            // -------------------------------------------- Dados profissionais
            $tabela->string('ocupacao_principal')->nullable();
            $tabela->string('empresa')->nullable();
            $tabela->string('telefone_empresa', 11)->nullable();
            $tabela->string('endereco_empresa')->nullable();
            $tabela->string('escolaridade', 10)->nullable();
            $tabela->string('curso_formacao')->nullable();

            // ------------------------------------------------------- Batismo
            $tabela->date('batismo_data')->nullable();
            $tabela->string('batismo_igreja')->nullable();
            $tabela->string('batismo_cidade')->nullable();
            $tabela->string('batismo_estado', 2)->nullable();

            // ------------------------------------------------ Igreja anterior
            $tabela->string('igreja_anterior_nome')->nullable();
            $tabela->string('igreja_anterior_cidade')->nullable();
            $tabela->string('igreja_anterior_estado', 2)->nullable();

            // ----------------------------------------- Preferencias e talentos
            $tabela->string('preferencia_esporte')->nullable();
            $tabela->string('preferencia_comida')->nullable();
            $tabela->string('preferencia_leitura')->nullable();
            $tabela->text('talentos')->nullable();

            // -------------------------------------------------------- Familia
            // Sem `conjuge_membro_id`: escolher o conjuge numa lista exigiria
            // expor a lista de membros numa tela publica.
            $tabela->string('conjuge_nome')->nullable();
            $tabela->string('conjuge_escolaridade', 10)->nullable();
            $tabela->string('conjuge_profissao')->nullable();
            $tabela->string('conjuge_religiao')->nullable();
            $tabela->date('data_casamento')->nullable();

            // ------------------------------------------------ Vida na igreja
            $tabela->boolean('pertence_pg')->default(false);
            $tabela->string('pg_qual')->nullable();
            $tabela->text('motivo_escolha_ibpaz')->nullable();

            $tabela->timestamps();

            $tabela->index(['status', 'created_at']);
            $tabela->index(['congregacao_id', 'status']);
        });

        Schema::create('pre_cadastro_filhos', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->foreignId('pre_cadastro_id')->constrained('pre_cadastros')->cascadeOnDelete();
            $tabela->string('nome');
            $tabela->date('data_nascimento')->nullable();
            $tabela->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pre_cadastro_filhos');
        Schema::dropIfExists('pre_cadastros');
    }
};
