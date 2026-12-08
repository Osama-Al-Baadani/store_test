<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('abandoned_carts', function (Blueprint $table) {
            // Null until a reminder push has been sent — keeps the reminder
            // job from re-notifying the same cart every time it runs. Reset
            // to null automatically whenever the cart itself changes (a new
            // updateOrCreate touches updated_at, not this column), so adding
            // another item after being reminded can trigger a fresh reminder
            // for the new state rather than going silent forever.
            $table->timestamp('reminded_at')->nullable()->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('abandoned_carts', function (Blueprint $table) {
            $table->dropColumn('reminded_at');
        });
    }
};
