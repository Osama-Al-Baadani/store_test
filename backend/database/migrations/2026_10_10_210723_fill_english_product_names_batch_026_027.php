<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Ships the next translated product names (batches 026_027) (database/data/english_names/) to every
 * environment on deploy. 0 of ~16.9k products had an English name, so the
 * app/website in English showed Arabic product names everywhere. Only fills
 * empty name_en — never overwrites a name entered in the panel. Later
 * batches add their own JSON file plus a migration like this one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('catalog:fill-english-names');
    }

    public function down(): void
    {
        // Data fill only; nothing to undo safely (admins may have edited since).
    }
};
