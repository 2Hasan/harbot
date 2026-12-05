<?php

use App\Plugins\PluginTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        PluginTable::create('withmigration', 'messages', function (Blueprint $table): void {
            $table->id();
            $table->string('body');
        });
    }

    public function down(): void
    {
        PluginTable::drop('withmigration', 'messages');
    }
};
