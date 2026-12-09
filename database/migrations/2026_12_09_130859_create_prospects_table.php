<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('website')->nullable();
            $table->string('domain')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('industry')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_role')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('source')->default('manual');
            $table->string('source_url')->nullable();
            $table->text('summary')->nullable();
            $table->unsignedTinyInteger('fit_score')->nullable();
            $table->json('fit_reasons')->nullable();
            $table->string('solution')->nullable();
            $table->text('suggested_angle')->nullable();
            $table->text('outreach_draft')->nullable();
            $table->string('status')->default('new');
            $table->text('notes')->nullable();
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'domain']);
            $table->index(['user_id', 'status', 'fit_score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospects');
    }
};
