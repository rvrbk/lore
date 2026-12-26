<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('kind', 12);
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('quarter')->default(0);
            $table->string('path');
            $table->string('original_name');
            $table->string('sha256', 64);
            $table->timestamps();

            $table->index(['user_id', 'year', 'quarter']);
            $table->unique(['user_id', 'kind', 'year', 'quarter', 'sha256']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_documents');
    }
};
