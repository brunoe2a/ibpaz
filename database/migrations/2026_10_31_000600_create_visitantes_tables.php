<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visitantes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $table->string('categoria', 12)->default('visitante');
            $table->string('situacao', 20)->default('novo');
            $table->string('nome');
            $table->string('sexo', 1)->nullable();
            $table->date('data_nascimento')->nullable();
            $table->string('celular', 11)->nullable();
            $table->string('email')->nullable();
            $table->string('bairro')->nullable();
            $table->string('cidade')->nullable();
            $table->string('como_conheceu')->nullable();
            $table->foreignId('convidado_por_membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->string('igreja_de_origem')->nullable();
            $table->date('primeira_visita_em')->nullable();
            $table->date('ultima_visita_em')->nullable();
            $table->date('ultimo_contato_em')->nullable();
            $table->date('congregado_em')->nullable();
            $table->foreignId('responsavel_user_id')->nullable()->constrained('users')->nullOnDelete();
            // Preenchido na conversao. A linha fica como historico de como a pessoa chegou.
            $table->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $table->string('origem', 15)->default('recepcao');
            $table->boolean('aceita_contato')->default(true);
            $table->timestamp('consentimento_em')->nullable();
            $table->string('consentimento_ip', 45)->nullable();
            $table->text('observacoes')->nullable();
            $table->timestamp('anonimizado_em')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['congregacao_id', 'situacao']);
            $table->index(['congregacao_id', 'celular']);
            $table->index(['situacao', 'ultima_visita_em']);
        });

        Schema::create('visitante_visitas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visitante_id')->constrained('visitantes')->cascadeOnDelete();
            $table->date('data');
            $table->string('ocasiao')->nullable();
            $table->foreignId('programacao_id')->nullable()->constrained('programacoes')->nullOnDelete();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['visitante_id', 'data']);
        });

        Schema::create('visitante_acompanhamentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visitante_id')->constrained('visitantes')->cascadeOnDelete();
            $table->date('data');
            $table->string('tipo', 10);
            $table->text('resultado')->nullable();
            $table->date('proximo_contato_em')->nullable();
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['visitante_id', 'data']);
        });

        Schema::table('evento_inscricoes', function (Blueprint $table): void {
            $table->foreignId('visitante_id')->nullable()->after('membro_id')
                ->constrained('visitantes')->nullOnDelete();
        });

        Schema::table('candidatos_batismo', function (Blueprint $table): void {
            $table->foreignId('visitante_id')->nullable()->after('membro_id')
                ->constrained('visitantes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('candidatos_batismo', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('visitante_id');
        });

        Schema::table('evento_inscricoes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('visitante_id');
        });

        Schema::dropIfExists('visitante_acompanhamentos');
        Schema::dropIfExists('visitante_visitas');
        Schema::dropIfExists('visitantes');
    }
};
