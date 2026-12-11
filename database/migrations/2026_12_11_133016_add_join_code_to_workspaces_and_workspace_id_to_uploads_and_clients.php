<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = ['uploads', 'clients'];

    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->string('join_code', 40)->nullable()->unique();
        });

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreignId('workspace_id')->nullable()->constrained();
            });

            // A file or client belongs to the workspace of the person who owns it.
            DB::table($table)->orderBy('id')->each(function (object $row) use ($table) {
                DB::table($table)->where('id', $row->id)->update([
                    'workspace_id' => DB::table('users')->where('id', $row->user_id)->value('workspace_id'),
                ]);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropConstrainedForeignId('workspace_id');
            });
        }

        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropUnique(['join_code']);
            $table->dropColumn('join_code');
        });
    }
};
