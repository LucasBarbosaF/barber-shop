<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE recurrence_plans DROP CONSTRAINT recurrence_plans_sessions_per_month_check');
        DB::statement('ALTER TABLE recurrence_plans DROP CONSTRAINT recurrence_plans_max_sessions_per_week_check');
        DB::statement('ALTER TABLE recurrence_plans ADD CONSTRAINT recurrence_plans_sessions_per_month_check CHECK (sessions_per_month >= 1)');
        DB::statement('ALTER TABLE recurrence_plans ADD CONSTRAINT recurrence_plans_max_sessions_per_week_check CHECK (max_sessions_per_week >= 1)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE recurrence_plans DROP CONSTRAINT recurrence_plans_sessions_per_month_check');
        DB::statement('ALTER TABLE recurrence_plans DROP CONSTRAINT recurrence_plans_max_sessions_per_week_check');
        DB::statement('ALTER TABLE recurrence_plans ADD CONSTRAINT recurrence_plans_sessions_per_month_check CHECK (sessions_per_month BETWEEN 1 AND 4)');
        DB::statement('ALTER TABLE recurrence_plans ADD CONSTRAINT recurrence_plans_max_sessions_per_week_check CHECK (max_sessions_per_week BETWEEN 1 AND 2)');
    }
};
