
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
        | PAYMENTS
        |--------------------------------------------------------------------------
        */

        Schema::create('payments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('attendance_id');

            $table->decimal('amount', 10, 2);
            $table->string('method', 16);
            $table->string('idempotency_key', 100);

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->foreign(['tenant_id', 'attendance_id'])
                ->references(['tenant_id', 'id'])
                ->on('attendances')
                ->restrictOnDelete();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'idempotency_key']);

            $table->index([
                'tenant_id',
                'attendance_id',
                'created_at'
            ]);
        });


        /*
        |--------------------------------------------------------------------------
        | PAYMENT REFUNDS
        |--------------------------------------------------------------------------
        */

        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('payment_id');

            $table->decimal('amount', 10, 2);
            $table->string('reason', 500);
            $table->string('idempotency_key', 100);

            $table->foreignId('refunded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->dateTime('refunded_at');

            $table->timestamps();

            $table->foreign(['tenant_id', 'payment_id'])
                ->references(['tenant_id', 'id'])
                ->on('payments')
                ->restrictOnDelete();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'idempotency_key']);

            $table->index([
                'tenant_id',
                'payment_id',
                'refunded_at'
            ]);
        });


        /*
        |--------------------------------------------------------------------------
        | PAYMENT EVENTS
        |--------------------------------------------------------------------------
        */

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('payment_id');
            $table->foreignId('refund_id')->nullable();

            $table->string('type', 24);
            $table->decimal('amount', 10, 2);

            $table->foreignId('actor_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('idempotency_key', 100);

            $table->dateTime('created_at')->useCurrent();

            $table->foreign(['tenant_id', 'payment_id'])
                ->references(['tenant_id', 'id'])
                ->on('payments')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'refund_id'])
                ->references(['tenant_id', 'id'])
                ->on('payment_refunds')
                ->restrictOnDelete();

            $table->unique([
                'tenant_id',
                'idempotency_key'
            ]);

            $table->index([
                'tenant_id',
                'payment_id',
                'created_at'
            ]);
        });


        /*
        |--------------------------------------------------------------------------
        | CASH REGISTERS
        |--------------------------------------------------------------------------
        */

        Schema::create('cash_registers', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('status', 16)->default('open');

            $table->decimal('opening_amount', 10, 2);
            $table->decimal('closing_amount', 10, 2)->nullable();
            $table->decimal('expected_amount', 10, 2)->nullable();
            $table->decimal('difference_amount', 10, 2)->nullable();

            $table->dateTime('opened_at');
            $table->dateTime('closed_at')->nullable();

            $table->foreignId('opened_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('closed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Coluna auxiliar para MySQL 5.7.
            // Não é gerada pelo banco.
            if (DB::getDriverName() === 'mysql') {
                $table->unsignedBigInteger('open_tenant_id')
                    ->nullable();
            }

            $table->timestamps();

            $table->unique(['tenant_id', 'id']);

            $table->index([
                'tenant_id',
                'status',
                'opened_at'
            ]);
        });


        /*
        |--------------------------------------------------------------------------
        | ONE OPEN CASH REGISTER PER TENANT
        |--------------------------------------------------------------------------
        */

        if (DB::getDriverName() === 'pgsql') {

            DB::statement("
                CREATE UNIQUE INDEX cash_registers_one_open_per_tenant
                ON cash_registers (tenant_id)
                WHERE status = 'open'
            ");

        } elseif (DB::getDriverName() === 'mysql') {

            // Remove triggers antigos, caso existam.
            DB::unprepared("
                DROP TRIGGER IF EXISTS cash_registers_before_insert
            ");

            DB::unprepared("
                DROP TRIGGER IF EXISTS cash_registers_before_update
            ");

            // Preenche automaticamente a coluna auxiliar.
            DB::unprepared("
                CREATE TRIGGER cash_registers_before_insert
                BEFORE INSERT ON cash_registers
                FOR EACH ROW
                BEGIN
                    SET NEW.open_tenant_id = CASE
                        WHEN NEW.status = 'open'
                        THEN NEW.tenant_id
                        ELSE NULL
                    END;
                END
            ");

            DB::unprepared("
                CREATE TRIGGER cash_registers_before_update
                BEFORE UPDATE ON cash_registers
                FOR EACH ROW
                BEGIN
                    SET NEW.open_tenant_id = CASE
                        WHEN NEW.status = 'open'
                        THEN NEW.tenant_id
                        ELSE NULL
                    END;
                END
            ");

            // Garante apenas um caixa aberto por empresa.
            DB::statement("
                CREATE UNIQUE INDEX cash_registers_one_open_per_tenant
                ON cash_registers (open_tenant_id)
            ");
        }


        /*
        |--------------------------------------------------------------------------
        | CASH TRANSACTIONS
        |--------------------------------------------------------------------------
        */

        Schema::create('cash_transactions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('cash_register_id');
            $table->foreignId('payment_id')->nullable();
            $table->foreignId('refund_id')->nullable();

            $table->string('type', 16);
            $table->decimal('amount', 10, 2);
            $table->string('description', 500);

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->foreign(['tenant_id', 'cash_register_id'])
                ->references(['tenant_id', 'id'])
                ->on('cash_registers')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'payment_id'])
                ->references(['tenant_id', 'id'])
                ->on('payments')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'refund_id'])
                ->references(['tenant_id', 'id'])
                ->on('payment_refunds')
                ->restrictOnDelete();

            $table->unique([
                'tenant_id',
                'payment_id'
            ]);

            $table->unique([
                'tenant_id',
                'refund_id'
            ]);

            $table->index([
                'tenant_id',
                'cash_register_id',
                'created_at'
            ]);
        });
    }


    /*
    |--------------------------------------------------------------------------
    | ROLLBACK
    |--------------------------------------------------------------------------
    */

    public function down(): void
    {
        Schema::dropIfExists('cash_transactions');

        if (DB::getDriverName() === 'mysql') {

            DB::unprepared("
                DROP TRIGGER IF EXISTS cash_registers_before_insert
            ");

            DB::unprepared("
                DROP TRIGGER IF EXISTS cash_registers_before_update
            ");

        } elseif (DB::getDriverName() === 'pgsql') {

            DB::statement("
                DROP INDEX IF EXISTS cash_registers_one_open_per_tenant
            ");
        }

        Schema::dropIfExists('cash_registers');
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('payments');
    }
};
