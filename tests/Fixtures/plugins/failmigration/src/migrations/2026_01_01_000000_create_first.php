<?php

use App\Plugins\PluginTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        PluginTable::create('failmigration', 'first', function (Blueprint $table): void {
            $table->id();
        });
    }

    public function down(): void
    {
        PluginTable::drop('failmigration', 'first');
    }
};
