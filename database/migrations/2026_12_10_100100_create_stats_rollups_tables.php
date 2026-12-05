<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily rollups (§8). They outlive the raw update logs and messages they are built from, so history stays
 * available after pruning.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('command_stats_daily', function (Blueprint $table): void {
            $table->date('date');
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->string('plugin_slug', 64);
            $table->string('command', 64);
            $table->unsignedInteger('executions')->default(0);
            $table->unsignedInteger('errors')->default(0);
            $table->unsignedInteger('avg_ms')->default(0);
            $table->unsignedInteger('p95_ms')->default(0);

            $table->primary(['date', 'bot_id', 'plugin_slug', 'command']);
        });

        Schema::create('bot_stats_daily', function (Blueprint $table): void {
            $table->date('date');
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('active_users')->default(0);
            $table->unsignedInteger('new_users')->default(0);
            $table->unsignedInteger('incoming')->default(0);
            $table->unsignedInteger('outgoing')->default(0);

            $table->primary(['date', 'bot_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_stats_daily');
        Schema::dropIfExists('command_stats_daily');
    }
};
