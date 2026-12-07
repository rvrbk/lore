<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            // Invoices made before this were all in euros.
            $table->string('currency', 3)->default('EUR');
            // Millionths of the invoice currency per euro; null for euro invoices.
            $table->unsignedBigInteger('exchange_rate')->nullable();
            $table->date('exchange_rate_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['currency', 'exchange_rate', 'exchange_rate_date']));
    }
};
