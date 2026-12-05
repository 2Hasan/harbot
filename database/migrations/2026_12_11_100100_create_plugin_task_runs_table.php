<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Runs of scheduled plugin tasks (§9): when each ran for a bot, how long it took, and how it ended.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plugin_task_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->string('plugin_slug', 64);
            $table->string('task', 64);
            $table->string('status', 16);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('ran_at');

            $table->index(['bot_id', 'plugin_slug', 'task', 'ran_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_task_runs');
    }
};
