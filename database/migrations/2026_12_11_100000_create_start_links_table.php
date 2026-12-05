<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Start links (§9): tracking links per bot. A user's first link is kept as their source.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('start_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('payload', 64);
            $table->timestamps();

            $table->unique(['bot_id', 'payload']);
        });

        Schema::table('bot_user', function (Blueprint $table): void {
            $table->foreignId('source_link_id')->nullable()->after('telegram_user_id')->constrained('start_links')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bot_user', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('source_link_id');
        });

        Schema::dropIfExists('start_links');
    }
};
