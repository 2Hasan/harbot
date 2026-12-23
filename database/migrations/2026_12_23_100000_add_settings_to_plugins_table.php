<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The settings a plugin shares across every bot, such as the API key of an outside service (§4).
     */
    public function up(): void
    {
        Schema::table('plugins', function (Blueprint $table): void {
            $table->json('settings')->nullable()->after('broken_reason');
        });
    }

    public function down(): void
    {
        Schema::table('plugins', function (Blueprint $table): void {
            $table->dropColumn('settings');
        });
    }
};
