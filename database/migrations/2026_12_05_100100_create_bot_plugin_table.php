<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which plugins run on which bot (§4, "Per-bot assignment"). The panel toggles arrive in phase 5.
     */
    public function up(): void
    {
        Schema::create('bot_plugin', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('plugin_id')->constrained('plugins')->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->boolean('free_text')->default(false);
            $table->unsignedSmallInteger('free_text_priority')->default(100);
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->unique(['bot_id', 'plugin_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_plugin');
    }
};
