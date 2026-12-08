<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $default = DB::getDriverName() === 'pgsql'
            ? DB::raw("'[\"cash\",\"pix\",\"card\"]'::jsonb")
            : DB::raw("(JSON_ARRAY('cash', 'pix', 'card'))");

        Schema::table('tenants', function (Blueprint $table) use ($default): void {
            $table->string('logo_path')->nullable();
            $table->json('payment_methods')->default($default);
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn(['logo_path', 'payment_methods']);
        });
    }
};
