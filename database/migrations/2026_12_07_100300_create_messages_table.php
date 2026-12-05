<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The conversation history (§5, §10): incoming and outgoing messages, edits, and callback presses.
     *
     * Media is stored as its type and Telegram file id only. Files are never downloaded.
     * search_text holds the normalized text (see ArabicText) and feeds the full-text index.
     */
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('chat_id')->constrained('chats')->cascadeOnDelete();
            $table->foreignId('telegram_user_id')->nullable()->constrained('telegram_users')->restrictOnDelete();
            $table->string('direction', 3);
            $table->string('source', 20)->nullable();
            $table->bigInteger('telegram_message_id')->nullable();
            $table->string('type', 20);
            $table->text('text')->nullable();
            $table->text('search_text')->nullable();
            $table->string('file_id', 255)->nullable();
            $table->json('payload')->nullable();
            $table->boolean('is_edited')->default(false);
            $table->boolean('is_rate_limited')->default(false);
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['bot_id', 'chat_id', 'created_at']);
            $table->index(['bot_id', 'telegram_user_id']);
            $table->index(['bot_id', 'chat_id', 'telegram_message_id']);
            $table->index('created_at');
        });

        // Full-text search over the normalized text. The simple configuration keeps Arabic words whole.
        DB::statement("CREATE INDEX messages_search_text_fulltext ON messages USING GIN (to_tsvector('simple', coalesce(search_text, '')))");
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
