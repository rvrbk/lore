<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('refresh_token');
            $table->boolean('needs_attention')->default(false);
            $table->timestamps();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('google_event_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('google_event_id');
        });
        Schema::dropIfExists('google_connections');
    }
};
