<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commission_periods', 'status')) {
            Schema::table('commission_periods', function (Blueprint $table): void {
                $table->string('status', 16)->nullable();
            });
        }

        DB::statement("
            UPDATE commission_periods AS period
            SET status = CASE
                WHEN EXISTS (
                    SELECT 1
                    FROM commission_payments AS payment
                    WHERE payment.tenant_id = period.tenant_id
                      AND payment.period_id = period.id
                )
                AND NOT EXISTS (
                    SELECT 1
                    FROM commissions AS commission
                    WHERE commission.tenant_id = period.tenant_id
                      AND commission.period_id = period.id
                      AND commission.amount > 0
                      AND commission.commission_payment_id IS NULL
                ) THEN 'paid'
                ELSE 'closed'
            END
            WHERE period.status IS NULL
        ");

        $this->dropCheck('commission_periods', 'commission_periods_status_check');
        DB::statement("ALTER TABLE commission_periods ADD CONSTRAINT commission_periods_status_check CHECK (status IN ('closed', 'paid'))");
        $this->setNotNullWithDefault('commission_periods', 'status', 'VARCHAR(16)', 'closed');
    }

    public function down(): void
    {
        $this->dropCheck('commission_periods', 'commission_periods_status_check');

        if (Schema::hasColumn('commission_periods', 'status')) {
            Schema::table('commission_periods', function (Blueprint $table): void {
                $table->dropColumn('status');
            });
        }
    }

    private function setNotNullWithDefault(string $table, string $column, string $definition, string $default): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE {$table} ALTER COLUMN {$column} SET DEFAULT '{$default}'");
            DB::statement("ALTER TABLE {$table} ALTER COLUMN {$column} SET NOT NULL");

            return;
        }

        DB::statement("ALTER TABLE {$table} MODIFY {$column} {$definition} NOT NULL DEFAULT '{$default}'");
    }

    private function dropCheck(string $table, string $constraint): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$constraint}");

            return;
        }

        $exists = DB::table('information_schema.table_constraints')
            ->where('constraint_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('constraint_name', $constraint)
            ->where('constraint_type', 'CHECK')
            ->exists();

        if ($exists) {
            DB::statement("ALTER TABLE {$table} DROP CHECK {$constraint}");
        }
    }
};
