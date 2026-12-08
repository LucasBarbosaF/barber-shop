
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('logo_path')->nullable();

            // MySQL 5.7 não aceita default JSON por expressão.
            // O valor será preenchido pela aplicação.
            $table->json('payment_methods')->nullable();
        });

        // Preenche os registros existentes.
        DB::table('tenants')
            ->whereNull('payment_methods')
            ->update([
                'payment_methods' => json_encode([
                    'cash',
                    'pix',
                    'card'
                ])
            ]);
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'logo_path',
                'payment_methods'
            ]);
        });
    }
};
