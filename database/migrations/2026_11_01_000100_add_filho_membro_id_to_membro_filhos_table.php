<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membro_filhos', function (Blueprint $table): void {
            // Filho que tambem e membro: aponta para a ficha dele.
            $table->foreignId('filho_membro_id')->nullable()->after('membro_id')
                ->constrained('membros')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('membro_filhos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('filho_membro_id');
        });
    }
};
