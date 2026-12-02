<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tables whose rows remember who created them. They stay shared: this is only a label. */
    private const TABLES = ['spaces', 'pages'];

    /**
     * Everything that exists today was made by the first account, which until recently was the only one that could be made.
     */
    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            });

            $firstUser = DB::table('users')->orderBy('id')->value('id');
            if ($firstUser !== null) {
                DB::table($table)->whereNull('created_by')->update(['created_by' => $firstUser]);
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropConstrainedForeignId('created_by');
            });
        }
    }
};
