<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every Telegram user who has interacted with any bot (§5, §10). One row per person, shared by all bots.
     * Telegram ids are signed 64-bit integers.
     */
    public function up(): void
    {
        Schema::create('telegram_users', function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('telegram_id')->unique();
            $table->string('first_name', 255);
            $table->string('last_name', 255)->nullable();
            $table->string('username', 64)->nullable()->index();
            $table->string('language_code', 16)->nullable();
            $table->boolean('is_premium')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_users');
    }
};
