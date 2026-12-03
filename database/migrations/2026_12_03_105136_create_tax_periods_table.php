<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('kind', 12);
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('quarter')->default(0);
            $table->date('due_on');
            $table->foreignId('reminder_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('reminded_at')->nullable();
            $table->dateTime('filed_at')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'kind', 'year', 'quarter']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_periods');
    }
};
