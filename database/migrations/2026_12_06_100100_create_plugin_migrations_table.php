<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which migrations of each plugin have run. Kept apart from the system's own migrations table (§4), so a
     * plugin's migrations can be rolled back on uninstall without touching the system's.
     */
    public function up(): void
    {
        Schema::create('plugin_migrations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plugin_id')->constrained('plugins')->cascadeOnDelete();
            $table->string('migration');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['plugin_id', 'migration']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_migrations');
    }
};
