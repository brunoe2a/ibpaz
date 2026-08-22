<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CPF, cargo eclesiastico, cidade e estado na ficha.
 *
 * **CPF** entra por necessidade do pre-cadastro: e a unica chave confiavel
 * para dizer se duas fichas sao da mesma pessoa. Nas planilhas do sistema
 * antigo o `Codigo` se repete entre arquivos (112 colisoes) e o nome nao serve
 * — o CPF, sim: 740 de 740 passam no digito verificador e nenhum se repete.
 *
 * E **nullable com unique**: membro antigo pode nao ter CPF, e o indice unico
 * do MySQL (e do SQLite) aceita NULL repetido. O que ele impede e o que
 * interessa: duas fichas com o mesmo CPF.
 *
 * **Cidade e estado** fecham um buraco que ja existia — a ficha tinha
 * `endereco`, `bairro` e `cep`, mas nao tinha cidade. Sem elas, 409 registros
 * da ficha-2 se perderiam na importacao.
 *
 * `cargo` fica so em `membros`: a ficha de batismo nao pergunta cargo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membros', function (Blueprint $tabela): void {
            $tabela->char('cpf', 11)->nullable()->unique()->after('nome');
            $tabela->string('cargo', 15)->nullable()->index()->after('forma_entrada');
            $tabela->string('cidade')->nullable()->after('bairro');
            $tabela->string('estado', 2)->nullable()->after('cidade');
        });

        Schema::table('candidatos_batismo', function (Blueprint $tabela): void {
            // Sem unique aqui de proposito: a mesma pessoa pode ter ficha de
            // candidato e ficha de membro com o mesmo CPF, e pode se inscrever
            // em mais de uma turma ao longo dos anos.
            $tabela->char('cpf', 11)->nullable()->index()->after('nome');
            $tabela->string('cidade')->nullable()->after('bairro');
            $tabela->string('estado', 2)->nullable()->after('cidade');
        });
    }

    public function down(): void
    {
        Schema::table('membros', function (Blueprint $tabela): void {
            $tabela->dropUnique(['cpf']);
            $tabela->dropIndex(['cargo']);
            $tabela->dropColumn(['cpf', 'cargo', 'cidade', 'estado']);
        });

        Schema::table('candidatos_batismo', function (Blueprint $tabela): void {
            $tabela->dropIndex(['cpf']);
            $tabela->dropColumn(['cpf', 'cidade', 'estado']);
        });
    }
};
