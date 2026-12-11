<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospect_search_runs', function (Blueprint $table) {
            $table->foreignId('preset_id')->nullable()->constrained('prospect_search_presets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('prospect_search_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('preset_id');
        });
    }
};
