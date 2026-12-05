<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Decks were replaced by the Uploads section. Their content is not brought back by rolling back. */
    public function up(): void
    {
        Schema::dropIfExists('deck_slides');
        Schema::dropIfExists('decks');
        Schema::dropIfExists('ledger_entries');
    }
};
