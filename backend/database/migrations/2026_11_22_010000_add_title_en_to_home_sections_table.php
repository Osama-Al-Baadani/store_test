<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * نفس فكرة name_en الموجودة على Product/Category/Brand — عنوان
     * القسم بالإنجليزي، فاضي لحد ما الإداري يعبّيه. الموقع يرجع يعرض
     * العنوان العربي تلقائياً لو هذا الحقل فاضي (نفس قاعدة localizedName
     * المستخدمة لباقي الأسماء).
     */
    public function up(): void
    {
        Schema::table('home_sections', function (Blueprint $table) {
            $table->string('title_en')->nullable()->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('home_sections', function (Blueprint $table) {
            $table->dropColumn('title_en');
        });
    }
};
