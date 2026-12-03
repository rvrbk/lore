<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('code', 10);
            $table->string('name');
            $table->string('type', 10);
            $table->timestamps();

            $table->unique(['user_id', 'code']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('number');
            $table->date('date');
            $table->string('description');
            $table->string('counterparty')->nullable();
            $table->string('country', 2)->nullable();
            $table->string('vat_number', 20)->nullable();
            $table->string('invoice_number', 60)->nullable();
            $table->string('treatment', 30)->nullable();
            $table->string('supply', 10)->nullable();
            $table->unsignedInteger('foreign_rate')->nullable();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('settles_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('request_key', 64)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'year', 'number']);
            $table->unique(['user_id', 'request_key']);
            $table->index(['user_id', 'date']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->restrictOnDelete();
            $table->foreignId('ledger_account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
            $table->string('box', 3)->nullable();
            $table->string('box_role', 4)->nullable();
            $table->bigInteger('box_amount')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('ledger_accounts');
    }
};
