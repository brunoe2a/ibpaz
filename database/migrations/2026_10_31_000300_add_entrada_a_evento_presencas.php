<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evento_presencas', function (Blueprint $table): void {
            $table->timestamp('entrada_em')->nullable()->after('presente');
            $table->foreignId('entrada_por')->nullable()->after('entrada_em')->constrained('users')->nullOnDelete();
            $table->string('entrada_origem', 10)->nullable()->after('entrada_por');

            $table->index(['evento_id', 'entrada_em']);
        });
    }

    public function down(): void
    {
        Schema::table('evento_presencas', function (Blueprint $table): void {
            $table->dropIndex(['evento_id', 'entrada_em']);
            $table->dropConstrainedForeignId('entrada_por');
            $table->dropColumn(['entrada_em', 'entrada_origem']);
        });
    }
};
