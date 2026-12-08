<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // ملاحظة داخلية بخصوص التعامل مع العميل (مثال: "اتصل قبل
            // الوصول — ما يرد على الواتساب") — تصنيف داخلي فقط، لا تصل
            // للعميل نفسه ولا للمندوب. مستقلة عن `notes` (ملاحظة العميل
            // نفسه من الشيك أوت) و`admin_notes` (سجل داخلي عام).
            $table->text('customer_handling_note')->nullable()->after('driver_notes');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('customer_handling_note');
        });
    }
};
