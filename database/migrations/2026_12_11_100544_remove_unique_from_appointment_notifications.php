
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_notifications', function (Blueprint $table) {
            $table->dropUnique(
                'appointment_notifications_tenant_user_appt_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('appointment_notifications', function (Blueprint $table) {
            $table->unique(
                ['tenant_id', 'user_id', 'appointment_id'],
                'appointment_notifications_tenant_user_appt_unique'
            );
        });
    }
};
