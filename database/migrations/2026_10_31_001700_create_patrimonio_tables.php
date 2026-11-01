<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patrimonio_categorias', function (Blueprint $table): void {
            $table->id();
            $table->string('nome');
            $table->string('tipo', 15);
            $table->unsignedSmallInteger('vida_util_meses')->default(120);
            $table->boolean('ativa')->default(true);
            $table->timestamps();
        });

        // Contador fora de `bens`: plaqueta de bem excluido nunca volta.
        Schema::create('patrimonio_sequencias', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('ultimo')->default(0);
        });
        DB::table('patrimonio_sequencias')->insert(['ultimo' => 0]);

        Schema::create('bens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('plaqueta', 20)->unique();
            $table->foreignId('categoria_id')->constrained('patrimonio_categorias')->restrictOnDelete();
            $table->string('nome');
            $table->text('descricao')->nullable();
            $table->string('marca')->nullable();
            $table->string('modelo')->nullable();
            $table->string('numero_serie')->nullable();
            $table->foreignId('setor_id')->nullable()->constrained('setores')->restrictOnDelete();
            $table->foreignId('departamento_id')->nullable()->constrained('departamentos')->nullOnDelete();
            $table->foreignId('responsavel_membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->date('data_aquisicao')->nullable();
            $table->decimal('valor_aquisicao', 12, 2)->default(0);
            $table->string('forma_aquisicao', 15)->default('compra');
            $table->foreignId('fornecedor_id')->nullable()->constrained('fornecedores')->nullOnDelete();
            $table->string('doador')->nullable();
            $table->string('documento')->nullable();
            $table->date('garantia_ate')->nullable();
            $table->string('status', 15)->default('ativo');
            $table->date('previsao_devolucao')->nullable();
            $table->date('baixado_em')->nullable();
            $table->string('motivo_baixa', 15)->nullable();
            $table->decimal('valor_baixa', 12, 2)->nullable();
            $table->foreignId('baixa_solicitada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('lancamento_baixa_id')->nullable()->constrained('lancamentos')->nullOnDelete();
            $table->foreignId('lancamento_id')->nullable()->constrained('lancamentos')->nullOnDelete();
            $table->foreignId('conta_pagar_id')->nullable()->constrained('contas_pagar')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'status']);
        });

        foreach (['bem_fotos', 'bem_documentos'] as $tabela) {
            Schema::create($tabela, function (Blueprint $table): void {
                $table->id();
                $table->foreignId('bem_id')->constrained('bens')->cascadeOnDelete();
                $table->string('caminho');
                $table->string('nome_original');
                $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        Schema::create('bem_movimentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bem_id')->constrained('bens')->cascadeOnDelete();
            $table->string('tipo', 15);
            $table->foreignId('origem_setor_id')->nullable()->constrained('setores')->nullOnDelete();
            $table->foreignId('destino_setor_id')->nullable()->constrained('setores')->nullOnDelete();
            $table->foreignId('origem_congregacao_id')->nullable()->constrained('congregacoes')->nullOnDelete();
            $table->foreignId('destino_congregacao_id')->nullable()->constrained('congregacoes')->nullOnDelete();
            $table->foreignId('destino_membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->string('destino_pessoa')->nullable();
            $table->date('data');
            $table->date('previsao_devolucao')->nullable();
            $table->text('observacao')->nullable();
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('inventarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('nome');
            $table->date('inicio');
            $table->date('fim')->nullable();
            $table->string('status', 10)->default('aberto');
            $table->foreignId('responsavel_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('inventario_itens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventario_id')->constrained('inventarios')->cascadeOnDelete();
            $table->foreignId('bem_id')->constrained('bens')->cascadeOnDelete();
            $table->foreignId('setor_esperado_id')->nullable()->constrained('setores')->nullOnDelete();
            $table->foreignId('setor_encontrado_id')->nullable()->constrained('setores')->nullOnDelete();
            $table->string('situacao', 15)->default('pendente');
            $table->string('estado', 10)->nullable();
            $table->foreignId('conferido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('conferido_em')->nullable();
            $table->timestamps();

            $table->unique(['inventario_id', 'bem_id']);
        });

        Schema::table('chamados_manutencao', function (Blueprint $table): void {
            $table->foreignId('bem_id')->nullable()->after('setor_id')->constrained('bens')->nullOnDelete();
        });

        Schema::table('financeiro_configuracoes', function (Blueprint $table): void {
            $table->decimal('patrimonio_alcada_baixa', 12, 2)->nullable();
            $table->foreignId('patrimonio_plano_venda_id')->nullable()->constrained('plano_contas')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('financeiro_configuracoes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('patrimonio_plano_venda_id');
            $table->dropColumn('patrimonio_alcada_baixa');
        });
        Schema::table('chamados_manutencao', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('bem_id');
        });
        Schema::dropIfExists('inventario_itens');
        Schema::dropIfExists('inventarios');
        Schema::dropIfExists('bem_movimentos');
        Schema::dropIfExists('bem_documentos');
        Schema::dropIfExists('bem_fotos');
        Schema::dropIfExists('bens');
        Schema::dropIfExists('patrimonio_sequencias');
        Schema::dropIfExists('patrimonio_categorias');
    }
};
