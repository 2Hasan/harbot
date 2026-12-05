<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A user as seen by one bot: status, first and last seen, and counts (§5, §10).
     * Status is active, blocked_bot, or banned. A banned user is ignored by this bot only.
     */
    public function up(): void
    {
        Schema::create('bot_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('telegram_user_id')->constrained('telegram_users')->restrictOnDelete();
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->unsignedInteger('message_count')->default(0);
            $table->unsignedInteger('rate_limited_count')->default(0);
            $table->timestamps();

            $table->unique(['bot_id', 'telegram_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_user');
    }
};
