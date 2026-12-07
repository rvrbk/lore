<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('project', 30);
            $table->string('subject', 120);
            $table->text('body');
            $table->json('slides');
            $table->dateTime('scheduled_at');
            $table->string('status', 20)->default('queued');
            $table->dateTime('previewed_at')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->string('linkedin_urn')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('linkedin_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('access_token');
            $table->dateTime('expires_at');
            $table->boolean('needs_attention')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('linkedin_connections');
        Schema::dropIfExists('social_posts');
    }
};
