<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(config('filecabinet.models.filecabinetTemplate.table'), function (Blueprint $table) {
            $table->boolean('show_children_content')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table(config('filecabinet.models.filecabinetTemplate.table'), fn (Blueprint $table) => $table->dropColumn('show_children_content'));
    }
};
