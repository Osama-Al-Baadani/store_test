<?php

use App\Models\AppSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('city')->default('الرياض');
            $table->string('address')->nullable();
            $table->decimal('lat', 10, 6);
            $table->decimal('lng', 10, 6);
            // Near-branch free/discounted delivery radius — same fields that
            // used to live as a single set on app_settings, now one row per
            // branch so each branch can have its own radius/fee/threshold.
            $table->float('radius_km')->default(5);
            $table->float('delivery_fee')->default(0);
            $table->float('free_threshold')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Seed the existing (only) branch from app_settings so nothing about
        // current behavior changes — the singleton fields stay authoritative
        // for the live app/website until a second branch actually launches.
        $s = AppSetting::current();
        \DB::table('branches')->insert([
            'name'           => 'الفرع الرئيسي',
            'city'           => 'الرياض',
            'lat'            => $s->branch_lat ?? 24.598000,
            'lng'            => $s->branch_lng ?? 46.639308,
            'radius_km'      => $s->free_delivery_radius_km ?? 5,
            'delivery_fee'   => $s->near_branch_delivery_fee ?? 0,
            'free_threshold' => $s->near_branch_free_threshold,
            'is_active'      => $s->free_delivery_near_branch_enabled ?? true,
            'sort_order'     => 0,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
