<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bots', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('telegram_id')->unique();
            $table->string('username', 64)->nullable();
            $table->string('name');
            $table->text('token');
            $table->text('webhook_secret');
            $table->string('photo_path')->nullable();
            $table->string('status', 20)->default('paused')->index();
            $table->string('time_zone', 64)->default('Asia/Bahrain');
            $table->unsignedInteger('webhook_pending_updates')->default(0);
            $table->text('webhook_last_error')->nullable();
            $table->timestamp('webhook_last_error_at')->nullable();
            $table->timestamp('webhook_checked_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bots');
    }
};
