<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = ['users', 'spaces', 'pages', 'tasks'];

    /** Every module there is at the time of writing: the existing installation keeps all of them. */
    private const ALL_MODULES = [
        'core', 'company', 'clients', 'hours', 'bookkeeping', 'scheduling',
        'social', 'prospects', 'deploy', 'analytics', 'monitors', 'incidents', 'vault',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreignId('workspace_id')->nullable()->constrained();
            });
        }

        // Everything that exists today was shared between the existing accounts, so it all moves into one workspace: the operator's own.
        if (! DB::table('users')->exists()) {
            return;
        }

        $workspaceId = DB::table('workspaces')->insertGetId([
            'name' => 'Lore',
            'modules' => json_encode(self::ALL_MODULES),
            'is_operator' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (self::TABLES as $table) {
            DB::table($table)->update(['workspace_id' => $workspaceId]);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropConstrainedForeignId('workspace_id');
            });
        }
    }
};
