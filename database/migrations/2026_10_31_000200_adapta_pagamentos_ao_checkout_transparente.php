<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evento_pagamentos', function (Blueprint $table): void {
            $table->dropColumn('url_pagamento');
            $table->string('metodo', 12)->default('pix')->after('gateway_id');
            $table->text('pix_copia_e_cola')->nullable()->after('valor');
            $table->mediumText('pix_qr_base64')->nullable()->after('pix_copia_e_cola');
        });
    }

    public function down(): void
    {
        Schema::table('evento_pagamentos', function (Blueprint $table): void {
            $table->dropColumn(['metodo', 'pix_copia_e_cola', 'pix_qr_base64']);
            $table->string('url_pagamento', 500)->nullable()->after('valor');
        });
    }
};
