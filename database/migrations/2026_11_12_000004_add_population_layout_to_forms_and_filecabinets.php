<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['form', 'filecabinet'] as $model)
            Schema::table(config("filecabinet.models.{$model}.table"), function (Blueprint $table) {
                $table->string('population_layout', 32)->nullable();
            });
    }

    public function down(): void
    {
        foreach (['form', 'filecabinet'] as $model)
            Schema::table(config("filecabinet.models.{$model}.table"), fn (Blueprint $table) => $table->dropColumn('population_layout'));
    }
};
