<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fornecedores', function (Blueprint $table): void {
            $table->id();
            $table->string('nome');
            $table->string('documento', 20)->nullable();
            $table->string('telefone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('chave_pix')->nullable();
            $table->text('observacoes')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('contas_pagar', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->foreignId('fornecedor_id')->nullable()->constrained('fornecedores')->nullOnDelete();
            $table->string('descricao');
            $table->foreignId('plano_conta_id')->constrained('plano_contas')->restrictOnDelete();
            $table->foreignId('fundo_id')->nullable()->constrained('fundos')->nullOnDelete();
            $table->foreignId('departamento_id')->nullable()->constrained('departamentos')->nullOnDelete();
            $table->decimal('valor', 12, 2);
            $table->date('vencimento');
            $table->date('competencia');
            $table->string('status', 10)->default('aberta');
            $table->foreignId('aprovado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('aprovado_em')->nullable();
            $table->date('pago_em')->nullable();
            $table->foreignId('conta_id')->nullable()->constrained('contas_financeiras')->nullOnDelete();
            $table->foreignId('lancamento_id')->nullable()->constrained('lancamentos')->nullOnDelete();
            $table->unsignedSmallInteger('parcela')->default(1);
            $table->unsignedSmallInteger('total_parcelas')->default(1);
            $table->uuid('grupo_id')->nullable();
            $table->uuid('serie_id')->nullable();
            $table->string('origem_type', 120)->nullable();
            $table->unsignedBigInteger('origem_id')->nullable();
            $table->string('motivo_cancelamento')->nullable();
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['congregacao_id', 'status', 'vencimento']);
            $table->index('grupo_id');
            $table->index('serie_id');
            $table->index(['origem_type', 'origem_id']);
        });

        Schema::create('conta_pagar_anexos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conta_pagar_id')->constrained('contas_pagar')->cascadeOnDelete();
            $table->string('caminho');
            $table->string('nome_original');
            $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('orcamentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->unsignedSmallInteger('ano');
            $table->string('status', 10)->default('rascunho');
            $table->timestamp('aprovado_em')->nullable();
            $table->timestamps();

            $table->unique(['congregacao_id', 'ano']);
        });

        Schema::create('orcamento_itens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('orcamento_id')->constrained('orcamentos')->cascadeOnDelete();
            $table->foreignId('plano_conta_id')->constrained('plano_contas')->restrictOnDelete();
            $table->foreignId('departamento_id')->nullable()->constrained('departamentos')->nullOnDelete();
            $table->unsignedTinyInteger('mes');
            $table->decimal('valor', 12, 2);
            $table->timestamps();

            $table->unique(['orcamento_id', 'plano_conta_id', 'departamento_id', 'mes'], 'orcamento_itens_conjunto');
        });

        Schema::create('extratos_importados', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas_financeiras')->cascadeOnDelete();
            $table->string('nome_arquivo');
            $table->string('formato', 3);
            $table->date('periodo_inicio')->nullable();
            $table->date('periodo_fim')->nullable();
            $table->unsignedInteger('total_linhas')->default(0);
            $table->foreignId('importado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('extrato_linhas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('extrato_id')->constrained('extratos_importados')->cascadeOnDelete();
            $table->foreignId('conta_id')->constrained('contas_financeiras')->cascadeOnDelete();
            $table->date('data');
            $table->string('descricao');
            // Assinado: negativo e debito, como o banco entrega.
            $table->decimal('valor', 14, 2);
            $table->string('documento', 120);
            $table->string('status', 10)->default('pendente');
            $table->foreignId('lancamento_id')->nullable()->constrained('lancamentos')->nullOnDelete();
            $table->timestamp('conciliado_em')->nullable();
            $table->string('motivo_ignorado')->nullable();
            $table->timestamps();

            $table->unique(['conta_id', 'documento']);
            $table->index(['conta_id', 'status', 'data']);
        });

        Schema::table('contas_financeiras', function (Blueprint $table): void {
            $table->string('codigo_contabil', 30)->nullable()->after('numero');
        });

        Schema::table('financeiro_configuracoes', function (Blueprint $table): void {
            $table->decimal('alcada_aprovacao', 12, 2)->default(1000)->after('data_inicio');
        });
    }

    public function down(): void
    {
        Schema::table('financeiro_configuracoes', fn (Blueprint $table) => $table->dropColumn('alcada_aprovacao'));
        Schema::table('contas_financeiras', fn (Blueprint $table) => $table->dropColumn('codigo_contabil'));
        Schema::dropIfExists('extrato_linhas');
        Schema::dropIfExists('extratos_importados');
        Schema::dropIfExists('orcamento_itens');
        Schema::dropIfExists('orcamentos');
        Schema::dropIfExists('conta_pagar_anexos');
        Schema::dropIfExists('contas_pagar');
        Schema::dropIfExists('fornecedores');
    }
};
