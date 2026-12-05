<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data exports (§9): users or conversations, as CSV or Excel. A file is deleted 24 hours after it was made.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bot_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 32);
            $table->string('format', 8);
            $table->json('filters');
            $table->string('status', 16)->default('queued');
            $table->string('file_path')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
    }
};
