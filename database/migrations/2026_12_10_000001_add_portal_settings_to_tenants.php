<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Configurações do Portal do Cliente por barbearia.
     *
     * Ficam em JSON no tenant pelo mesmo motivo de `payment_methods` e
     * `whatsapp_settings`: é configuração de uma barbearia, não uma entidade
     * com ciclo de vida próprio. Os valores padrão vivem em
     * `Tenant::PORTAL_DEFAULTS`, então a ausência da coluna (ou de uma chave)
     * não deixa o portal num estado indefinido.
     */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->json('portal_settings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('portal_settings');
        });
    }
};
