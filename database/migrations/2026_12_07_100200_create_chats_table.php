<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every chat a bot has seen: private chats, groups, supergroups, and channels (§10).
     * Group ids are negative, so the id is a signed 64-bit integer.
     */
    public function up(): void
    {
        Schema::create('chats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->bigInteger('telegram_chat_id');
            $table->string('type', 20);
            $table->string('title', 255)->nullable();
            $table->string('member_status', 20)->nullable();
            $table->timestamps();

            $table->unique(['bot_id', 'telegram_chat_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chats');
    }
};
