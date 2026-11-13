<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conteudo que a API entrega ao site institucional: textos, banners e lideranca.
 *
 * Imagens guardam so o UUID (ImagemDoSite); a URL e montada na resposta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_configuracoes', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->foreignId('congregacao_id')->unique()->constrained('congregacoes')->cascadeOnDelete();
            $tabela->text('apresentacao')->nullable();
            $tabela->text('missao')->nullable();
            $tabela->text('visao')->nullable();
            $tabela->json('valores')->nullable();
            $tabela->json('notas')->nullable();
            $tabela->string('whatsapp', 13)->nullable();
            $tabela->string('instagram_url')->nullable();
            $tabela->string('facebook_url')->nullable();
            $tabela->string('youtube_url')->nullable();
            $tabela->string('grupo_whatsapp_url')->nullable();
            $tabela->string('mapa_url')->nullable();
            $tabela->decimal('latitude', 10, 7)->nullable();
            $tabela->decimal('longitude', 10, 7)->nullable();
            $tabela->string('pix_tipo', 10)->nullable();
            $tabela->string('pix_chave')->nullable();
            $tabela->string('pix_recebedor')->nullable();
            $tabela->string('cnpj', 14)->nullable();
            $tabela->uuid('pix_qr_imagem')->nullable();
            $tabela->string('pg_coordenacao_nome')->nullable();
            $tabela->string('pg_coordenacao_whatsapp', 13)->nullable();
            $tabela->string('pg_texto')->nullable();
            $tabela->timestamps();
        });

        Schema::create('site_banners', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->foreignId('congregacao_id')->constrained('congregacoes')->cascadeOnDelete();
            $tabela->string('rotulo', 60)->nullable();
            $tabela->string('titulo', 120);
            $tabela->string('texto', 300)->nullable();
            $tabela->string('botao_texto', 40)->nullable();
            $tabela->string('botao_url')->nullable();
            $tabela->uuid('imagem');
            $tabela->unsignedSmallInteger('ordem')->default(0);
            $tabela->boolean('ativo')->default(true);
            $tabela->date('inicio_em')->nullable();
            $tabela->date('fim_em')->nullable();
            $tabela->timestamps();

            $tabela->index(['congregacao_id', 'ativo', 'ordem']);
        });

        Schema::create('site_lideres', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->foreignId('congregacao_id')->constrained('congregacoes')->cascadeOnDelete();
            $tabela->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $tabela->string('nome');
            $tabela->string('cargo', 80);
            $tabela->string('descricao', 300)->nullable();
            $tabela->uuid('foto')->nullable();
            $tabela->string('instagram', 60)->nullable();
            $tabela->unsignedSmallInteger('ordem')->default(0);
            $tabela->boolean('ativo')->default(true);
            $tabela->timestamps();

            $tabela->index(['congregacao_id', 'ativo', 'ordem']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_lideres');
        Schema::dropIfExists('site_banners');
        Schema::dropIfExists('site_configuracoes');
    }
};
