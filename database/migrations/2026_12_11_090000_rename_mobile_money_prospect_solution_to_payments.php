<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('prospects')->where('solution', 'mobile-money')->update(['solution' => 'payments']);
    }

    public function down(): void
    {
        DB::table('prospects')->where('solution', 'payments')->update(['solution' => 'mobile-money']);
    }
};
