<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Only existing tasks whose maker is certain get one: those added while the first account was the only one, except the cards incidents opened by themselves.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });

        [$firstUser, $secondUser] = DB::table('users')->orderBy('id')->limit(2)->get()->pad(2, null)->all();
        if ($firstUser === null) {
            return;
        }

        DB::table('tasks')
            ->when($secondUser, fn ($query) => $query->where('created_at', '<', $secondUser->created_at))
            ->whereNotIn('id', DB::table('incidents')->whereNotNull('task_id')->select('task_id'))
            ->update(['created_by' => $firstUser->id]);
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
