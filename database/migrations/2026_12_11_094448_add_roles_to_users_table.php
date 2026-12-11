<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An account can hold several roles and switch between them. `role` stays as the admin flag; `roles` holds the full set
     * and `active_role` the one whose menu is shown right now.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('roles')->nullable();
            $table->string('active_role')->nullable();
        });

        DB::table('users')->orderBy('id')->each(fn (object $user) => DB::table('users')->where('id', $user->id)->update(['roles' => json_encode([$user->role])]));
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['roles', 'active_role']);
        });
    }
};
