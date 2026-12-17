<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Clients and prospects keep working without a contact; deleting a contact only unlinks them. A contact's follow-up reminder goes with it. */
    public function up(): void
    {
        foreach (['clients', 'prospects'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            });
        }

        Schema::table('reminders', function (Blueprint $blueprint) {
            $blueprint->foreignId('contact_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['clients', 'prospects', 'reminders'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropConstrainedForeignId('contact_id');
            });
        }
    }
};
