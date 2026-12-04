<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200)->unique();
            $table->text('body')->default('');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('decks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('style', 40);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('deck_slides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deck_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('layout', 20);
            $table->foreignId('ledger_entry_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('body')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deck_slides');
        Schema::dropIfExists('decks');
        Schema::dropIfExists('ledger_entries');
    }
};
