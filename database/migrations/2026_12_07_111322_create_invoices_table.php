<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('street', 200)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('city', 200)->nullable();
            $table->string('email', 200)->nullable();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('brand', 30);
            $table->string('number', 60)->nullable();
            $table->date('date');
            $table->date('supplied_on');
            $table->date('due_on');
            $table->string('treatment', 30);
            $table->boolean('reverse_charged')->default(false);
            $table->string('supply', 10)->nullable();
            $table->unsignedInteger('foreign_rate')->nullable();
            $table->string('category', 10);
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->json('lines');
            $table->json('seller')->nullable();
            $table->json('buyer')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('credits_id')->nullable()->unique()->constrained('invoices')->restrictOnDelete();
            $table->date('hours_until')->nullable();
            $table->string('hours_fingerprint', 64)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn(['street', 'postal_code', 'city', 'email']));
    }
};
