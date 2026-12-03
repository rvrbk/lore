<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('rate');
            $table->string('country', 2)->nullable();
            $table->string('vat_number', 20)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });

        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('date');
            $table->unsignedSmallInteger('minutes');
            $table->string('description', 200);
            $table->boolean('billable')->default(false);
            $table->unsignedInteger('rate')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained();
            $table->date('billed_externally_on')->nullable();
            $table->string('request_key', 64)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'request_key']);
            $table->index(['user_id', 'date']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('hours_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('hours_reminded_at'));
        Schema::dropIfExists('time_entries');
        Schema::dropIfExists('clients');
    }
};
