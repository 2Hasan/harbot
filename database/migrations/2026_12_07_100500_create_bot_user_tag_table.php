<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The tags of a user on one bot (§10). The pair (bot_id, telegram_user_id) references bot_user,
     * so removing a bot-user row removes its tags.
     */
    public function up(): void
    {
        Schema::create('bot_user_tag', function (Blueprint $table): void {
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('telegram_user_id')->constrained('telegram_users')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();

            $table->foreign(['bot_id', 'telegram_user_id'])
                ->references(['bot_id', 'telegram_user_id'])
                ->on('bot_user')
                ->cascadeOnDelete();

            $table->unique(['bot_id', 'telegram_user_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_user_tag');
    }
};
