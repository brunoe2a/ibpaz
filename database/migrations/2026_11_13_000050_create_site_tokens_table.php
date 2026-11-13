<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tokens de acesso da API publica de leitura que alimenta o site.
 *
 * Guarda so o hash SHA-256 do token: quem le o banco (ou um backup) nao
 * consegue se passar pelo site. O texto do token aparece uma unica vez, na
 * geracao.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_tokens', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->string('nome', 80);
            $tabela->char('token_hash', 64)->unique();
            $tabela->timestamp('ultimo_uso_em')->nullable();
            $tabela->timestamp('revogado_em')->nullable();
            $tabela->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $tabela->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_tokens');
    }
};
