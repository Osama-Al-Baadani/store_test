<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('picker_user_id')->nullable()->after('branch_id')->constrained('users')->nullOnDelete();
            $table->foreignId('qc_user_id')->nullable()->after('picker_user_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('picker_user_id');
            $table->dropConstrainedForeignId('qc_user_id');
        });
    }
};
