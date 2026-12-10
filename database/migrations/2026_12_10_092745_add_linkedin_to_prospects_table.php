<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            $table->string('contact_linkedin')->nullable()->after('contact_email');
            $table->string('company_linkedin')->nullable()->after('contact_linkedin');
        });
    }

    public function down(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            $table->dropColumn(['contact_linkedin', 'company_linkedin']);
        });
    }
};
