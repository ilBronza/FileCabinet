<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(config('filecabinet.models.filecabinetTemplate.table'), function (Blueprint $table) {
            // null = use filecabinet.pdf.required_fields_missing, 'none' | 'warning' | 'error'
            $table->string('pdf_required_fields_missing', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table(config('filecabinet.models.filecabinetTemplate.table'), fn (Blueprint $table) => $table->dropColumn('pdf_required_fields_missing'));
    }
};
