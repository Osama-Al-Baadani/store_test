<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * تطبيق الموصلين (المرحلة الأولى): الحقول اللي يحتاجها مسار التوصيل
     * بعد "جاهز للتوصيل" — من يوصّل الطلب، صورة الاستلام والتسليم،
     * المبلغ الفعلي المحصّل عند الدفع عند الاستلام، وسبب فشل التسليم
     * إن وُجد. نفس نمط picker_user_id/qc_user_id الموجود فعلاً.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('driver_user_id')->nullable()->after('qc_user_id')->constrained('users')->nullOnDelete();
            $table->string('pickup_photo_path')->nullable()->after('driver_user_id');
            $table->string('delivery_photo_path')->nullable()->after('pickup_photo_path');
            $table->decimal('cod_collected_amount', 10, 2)->nullable()->after('delivery_photo_path');
            $table->string('delivery_failed_reason')->nullable()->after('cod_collected_amount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('driver_user_id');
            $table->dropColumn(['pickup_photo_path', 'delivery_photo_path', 'cod_collected_amount', 'delivery_failed_reason']);
        });
    }
};
