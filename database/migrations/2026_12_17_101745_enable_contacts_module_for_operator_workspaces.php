<?php

use App\Models\Workspace;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Contacts is an internal module, which only exists where it is listed: switch it on in the operator's own workspace. */
    public function up(): void
    {
        Workspace::where('is_operator', true)->each(function (Workspace $workspace): void {
            $workspace->update(['modules' => array_values(array_unique([...($workspace->modules ?? []), 'contacts']))]);
        });
    }

    public function down(): void
    {
        Workspace::where('is_operator', true)->each(function (Workspace $workspace): void {
            $workspace->update(['modules' => array_values(array_diff($workspace->modules ?? [], ['contacts']))]);
        });
    }
};
