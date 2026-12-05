<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The update log (§8): one row for every update the bot processed, with what handled it and how long it took.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('update_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('telegram_chat_id')->nullable();
            $table->bigInteger('telegram_user_id')->nullable();
            $table->string('plugin_slug', 64)->nullable();
            $table->string('command', 64)->nullable();
            $table->string('result', 16);
            $table->string('note', 32)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('error_class', 160)->nullable();
            $table->text('error_message')->nullable();
            $table->text('trace')->nullable();
            $table->timestamp('created_at');

            $table->index(['bot_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('update_logs');
    }
};
