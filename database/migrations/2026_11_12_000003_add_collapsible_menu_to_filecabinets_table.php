<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(config('filecabinet.models.filecabinet.table'), function (Blueprint $table) {
            $table->boolean('collapsible_menu')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table(config('filecabinet.models.filecabinet.table'), fn (Blueprint $table) => $table->dropColumn('collapsible_menu'));
    }
};
