<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-bot operations (§6): the flood limit and cooldown, and maintenance mode with its message.
     */
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table): void {
            $table->unsignedSmallInteger('flood_limit')->default(20);
            $table->unsignedSmallInteger('flood_cooldown')->default(60);
            $table->boolean('in_maintenance')->default(false)->index();
            $table->text('maintenance_message')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bots', function (Blueprint $table): void {
            $table->dropColumn(['flood_limit', 'flood_cooldown', 'in_maintenance', 'maintenance_message']);
        });
    }
};
