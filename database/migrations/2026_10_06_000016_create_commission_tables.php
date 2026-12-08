
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
        |--------------------------------------------------------------------------
        | ATTENDANCE ITEMS - COMPOSITE UNIQUE KEY
        |--------------------------------------------------------------------------
        */

        Schema::table('attendance_items', function (Blueprint $table) {
            $table->unique(['tenant_id', 'id']);
        });


        /*
        |--------------------------------------------------------------------------
        | COMMISSION RULES
        |--------------------------------------------------------------------------
        */

        Schema::create('commission_rules', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('barber_id');
            $table->foreignId('service_id')->nullable();

            $table->string('calculation_type', 16)
                ->default('percentage');

            $table->decimal('percentage', 5, 2)->nullable();
            $table->decimal('fixed_amount', 10, 2)->nullable();

            // Coluna auxiliar para MySQL 5.7.
            if (DB::getDriverName() === 'mysql') {
                $table->unsignedTinyInteger('default_rule_key')
                    ->nullable();
            }

            $table->timestamps();

            $table->foreign(['tenant_id', 'barber_id'])
                ->references(['tenant_id', 'id'])
                ->on('barbers')
                ->cascadeOnDelete();

            $table->foreign(['tenant_id', 'service_id'])
                ->references(['tenant_id', 'id'])
                ->on('services')
                ->cascadeOnDelete();

            $table->unique(['tenant_id', 'id']);

            $table->index([
                'tenant_id',
                'barber_id',
                'service_id'
            ]);
        });


        /*
        |--------------------------------------------------------------------------
        | COMMISSION RULES - UNIQUE DEFAULT RULE
        |--------------------------------------------------------------------------
        */

        if (DB::getDriverName() === 'pgsql') {

            DB::statement("
                CREATE UNIQUE INDEX commission_rules_one_default_per_barber
                ON commission_rules (tenant_id, barber_id)
                WHERE service_id IS NULL
            ");

            DB::statement("
                CREATE UNIQUE INDEX commission_rules_one_service_rule_per_barber
                ON commission_rules (tenant_id, barber_id, service_id)
                WHERE service_id IS NOT NULL
            ");

        } elseif (DB::getDriverName() === 'mysql') {

            DB::unprepared("
                DROP TRIGGER IF EXISTS commission_rules_before_insert
            ");

            DB::unprepared("
                DROP TRIGGER IF EXISTS commission_rules_before_update
            ");

            // Regra padrão recebe 1.
            // Regras específicas recebem NULL.
            DB::unprepared("
                CREATE TRIGGER commission_rules_before_insert
                BEFORE INSERT ON commission_rules
                FOR EACH ROW
                BEGIN
                    SET NEW.default_rule_key = CASE
                        WHEN NEW.service_id IS NULL THEN 1
                        ELSE NULL
                    END;
                END
            ");

            DB::unprepared("
                CREATE TRIGGER commission_rules_before_update
                BEFORE UPDATE ON commission_rules
                FOR EACH ROW
                BEGIN
                    SET NEW.default_rule_key = CASE
                        WHEN NEW.service_id IS NULL THEN 1
                        ELSE NULL
                    END;
                END
            ");

            // Somente uma regra padrão por barbeiro.
            DB::statement("
                CREATE UNIQUE INDEX commission_rules_one_default_per_barber
                ON commission_rules (
                    tenant_id,
                    barber_id,
                    default_rule_key
                )
            ");

            // Somente uma regra por serviço e barbeiro.
            DB::statement("
                CREATE UNIQUE INDEX commission_rules_one_service_rule_per_barber
                ON commission_rules (
                    tenant_id,
                    barber_id,
                    service_id
                )
            ");
        }


        /*
        |--------------------------------------------------------------------------
        | COMMISSION PERIODS
        |--------------------------------------------------------------------------
        */

        Schema::create('commission_periods', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->date('period_start');
            $table->date('period_end');

            $table->string('status', 16)
                ->default('closed');

            $table->foreignId('closed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->dateTime('closed_at');

            $table->timestamps();

            $table->unique(['tenant_id', 'id']);

            $table->index([
                'tenant_id',
                'period_start',
                'period_end'
            ]);
        });


        /*
        |--------------------------------------------------------------------------
        | COMMISSION PAYMENTS
        |--------------------------------------------------------------------------
        */

        Schema::create('commission_payments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('period_id');
            $table->foreignId('barber_id');

            $table->decimal('amount', 10, 2);

            $table->string('idempotency_key', 100);

            $table->foreignId('paid_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->dateTime('paid_at');

            $table->timestamps();

            $table->foreign(['tenant_id', 'period_id'])
                ->references(['tenant_id', 'id'])
                ->on('commission_periods')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'barber_id'])
                ->references(['tenant_id', 'id'])
                ->on('barbers')
                ->restrictOnDelete();

            $table->unique(['tenant_id', 'id']);

            $table->unique([
                'tenant_id',
                'period_id',
                'barber_id'
            ]);

            $table->unique([
                'tenant_id',
                'period_id',
                'barber_id',
                'id'
            ]);

            $table->unique([
                'tenant_id',
                'idempotency_key'
            ]);

            $table->index([
                'tenant_id',
                'barber_id',
                'paid_at'
            ]);
        });


        /*
        |--------------------------------------------------------------------------
        | COMMISSIONS
        |--------------------------------------------------------------------------
        */

        Schema::create('commissions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('period_id');
            $table->foreignId('attendance_item_id');
            $table->foreignId('barber_id');
            $table->foreignId('service_id');

            $table->foreignId('commission_payment_id')
                ->nullable();

            $table->string('barber_name_snapshot', 150);
            $table->string('service_name_snapshot', 150);

            $table->string('calculation_type_snapshot', 16);

            $table->decimal('percentage_snapshot', 5, 2)
                ->nullable();

            $table->decimal('fixed_amount_snapshot', 10, 2)
                ->nullable();

            $table->decimal('amount', 10, 2);

            $table->timestamps();

            $table->foreign(['tenant_id', 'period_id'])
                ->references(['tenant_id', 'id'])
                ->on('commission_periods')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'attendance_item_id'])
                ->references(['tenant_id', 'id'])
                ->on('attendance_items')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'barber_id'])
                ->references(['tenant_id', 'id'])
                ->on('barbers')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'service_id'])
                ->references(['tenant_id', 'id'])
                ->on('services')
                ->restrictOnDelete();

            $table->foreign(
                [
                    'tenant_id',
                    'period_id',
                    'barber_id',
                    'commission_payment_id'
                ],
                'commissions_commission_payment_foreign'
            )
                ->references([
                    'tenant_id',
                    'period_id',
                    'barber_id',
                    'id'
                ])
                ->on('commission_payments')
                ->restrictOnDelete();

            $table->unique(['tenant_id', 'id']);

            $table->unique([
                'tenant_id',
                'attendance_item_id'
            ]);

            $table->index(
                [
                    'tenant_id',
                    'period_id',
                    'barber_id',
                    'commission_payment_id'
                ],
                'commissions_period_barber_payment_index'
            );
        });
    }


    /*
    |--------------------------------------------------------------------------
    | ROLLBACK
    |--------------------------------------------------------------------------
    */

    public function down(): void
    {
        Schema::dropIfExists('commissions');

        Schema::dropIfExists('commission_payments');

        Schema::dropIfExists('commission_periods');

        if (DB::getDriverName() === 'mysql') {

            DB::unprepared("
                DROP TRIGGER IF EXISTS commission_rules_before_insert
            ");

            DB::unprepared("
                DROP TRIGGER IF EXISTS commission_rules_before_update
            ");
        }

        Schema::dropIfExists('commission_rules');

        Schema::table('attendance_items', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'id']);
        });
    }
};
