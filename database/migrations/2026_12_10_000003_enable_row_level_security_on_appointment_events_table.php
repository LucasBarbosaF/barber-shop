<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE appointment_events ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE appointment_events FORCE ROW LEVEL SECURITY');

        foreach (['SELECT', 'INSERT', 'UPDATE', 'DELETE'] as $operation) {
            $policy = 'appointment_events_'.strtolower($operation);
            $clause = match ($operation) {
                'SELECT', 'DELETE' => 'USING (tenant_id = app.current_tenant_id())',
                'INSERT' => 'WITH CHECK (tenant_id = app.current_tenant_id())',
                'UPDATE' => 'USING (tenant_id = app.current_tenant_id()) WITH CHECK (tenant_id = app.current_tenant_id())',
            };
            DB::statement("CREATE POLICY {$policy} ON appointment_events FOR {$operation} {$clause}");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (['select', 'insert', 'update', 'delete'] as $operation) {
            DB::statement("DROP POLICY IF EXISTS appointment_events_{$operation} ON appointment_events");
        }

        DB::statement('ALTER TABLE appointment_events NO FORCE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE appointment_events DISABLE ROW LEVEL SECURITY');
    }
};
