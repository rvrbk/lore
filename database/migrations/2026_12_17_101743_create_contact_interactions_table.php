<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->date('happened_on');
            $table->string('channel', 20);
            $table->text('note');
            $table->timestamps();

            $table->index(['contact_id', 'happened_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_interactions');
    }
};
