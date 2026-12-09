
<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL 5.7 / Percona 5.7 não aplica CHECK.
        // As validações serão realizadas pela aplicação Laravel.
    }

    public function down(): void
    {
        // Não há alteração estrutural para reverter.
    }
};
