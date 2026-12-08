<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The "payment methods" FAQ (seeded, shown in the app and website) said
     * "STC Pay", which was never integrated — PayMob's checkout offers cards
     * (mada/Visa/Mastercard) and Apple Pay. Only rewrites that exact seeded
     * answer, so an FAQ an admin has since rewritten is left alone.
     */
    public function up(): void
    {
        DB::table('faqs')
            ->where('answer', 'نقبل مدى (Mada)، Apple Pay، STC Pay، والدفع نقداً عند الاستلام.')
            ->update([
                'answer'     => 'نقبل مدى، فيزا، ماستركارد، Apple Pay، والدفع نقداً عند الاستلام.',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('faqs')
            ->where('answer', 'نقبل مدى، فيزا، ماستركارد، Apple Pay، والدفع نقداً عند الاستلام.')
            ->update(['answer' => 'نقبل مدى (Mada)، Apple Pay، STC Pay، والدفع نقداً عند الاستلام.']);
    }
};
