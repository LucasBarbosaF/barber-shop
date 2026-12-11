<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Histórico de alterações de um agendamento.
     *
     * O agendamento guarda apenas o estado atual; cancelamento e reagendamento
     * precisam do "de onde veio / para onde foi" para auditoria e para o painel
     * administrativo entender o que aconteceu. `metadata` carrega o detalhe que
     * varia por tipo (horário anterior, barbeiro anterior, etc.) sem inflar a
     * tabela de agendamentos com colunas de uso esporádico.
     */
    public function up(): void
    {
        Schema::create('appointment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('appointment_id');
            $table->string('type', 24);
            $table->string('origin', 24)->default('portal');
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->string('reason', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->dateTimes();

            $table->foreign(['tenant_id', 'appointment_id'])
                ->references(['tenant_id', 'id'])
                ->on('appointments')
                ->cascadeOnDelete();
            $table->index(['tenant_id', 'appointment_id', 'created_at']);
        });

        DB::statement("ALTER TABLE appointment_events ADD CONSTRAINT appointment_events_type_check CHECK (type IN ('created', 'rescheduled', 'canceled'))");
        DB::statement("ALTER TABLE appointment_events ADD CONSTRAINT appointment_events_origin_check CHECK (origin IN ('portal', 'admin', 'whatsapp'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_events');
    }
};
