<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('albuns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            // Apagar o evento não leva as fotos embora: o álbum só perde o vínculo.
            $table->foreignId('evento_id')->nullable()->unique()->constrained('eventos')->nullOnDelete();
            $table->string('titulo');
            $table->string('slug')->unique();
            $table->text('descricao')->nullable();
            $table->date('data')->nullable();
            $table->boolean('publico')->default(false);
            $table->unsignedBigInteger('capa_foto_id')->nullable();
            $table->timestamps();

            $table->index(['congregacao_id', 'data']);
            $table->index(['publico', 'data']);
        });

        Schema::create('album_fotos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('album_id')->constrained('albuns')->cascadeOnDelete();
            $table->string('caminho');
            $table->string('caminho_miniatura');
            $table->unsignedInteger('largura');
            $table->unsignedInteger('altura');
            $table->unsignedInteger('bytes');
            $table->timestamp('analisada_em')->nullable();
            $table->foreignId('enviada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('album_foto_membros', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('album_foto_id')->constrained('album_fotos')->cascadeOnDelete();
            $table->foreignId('membro_id')->constrained('membros')->cascadeOnDelete();
            $table->string('origem', 10);
            $table->string('status', 10);
            $table->decimal('distancia', 5, 4)->nullable();
            $table->json('caixa')->nullable();
            $table->foreignId('revisado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revisado_em')->nullable();
            $table->timestamps();

            $table->unique(['album_foto_id', 'membro_id']);
            $table->index(['membro_id', 'status']);
        });

        Schema::create('membro_rostos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('membro_id')->unique()->constrained('membros')->cascadeOnDelete();
            // Cifrado pelo cast do model: dado biométrico nunca fica legível no banco.
            $table->text('descritor');
            $table->timestamps();
        });

        Schema::table('membros', function (Blueprint $table): void {
            $table->timestamp('consentimento_facial_em')->nullable()->after('observacoes');
            $table->foreignId('consentimento_facial_por')->nullable()->after('consentimento_facial_em')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('membro_id')->nullable()->unique()->after('congregacao_id')
                ->constrained('membros')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('membro_id');
        });

        Schema::table('membros', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('consentimento_facial_por');
            $table->dropColumn('consentimento_facial_em');
        });

        Schema::dropIfExists('membro_rostos');
        Schema::dropIfExists('album_foto_membros');
        Schema::dropIfExists('album_fotos');
        Schema::dropIfExists('albuns');
    }
};
