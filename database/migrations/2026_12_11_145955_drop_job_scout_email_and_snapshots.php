<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('job_scout_snapshots');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('job_scout_email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('job_scout_email')->nullable();
        });

        Schema::create('job_scout_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('new_matches');
            $table->timestamps();
            $table->unique(['user_id', 'day']);
        });
    }
};
