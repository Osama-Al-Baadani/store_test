<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// A section could only ever carry one app banner and one web banner —
// replaced by a repeatable list per platform so admins can add several,
// shown in rotation. The old single-image columns are left in place
// (unused going forward) and backfilled here as the first item of each
// new list, so an existing section's banner still shows without anyone
// having to re-upload it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_sections', function (Blueprint $table) {
            $table->json('banners_app')->nullable()->after('banner_link');
            $table->json('banners_web')->nullable()->after('banner_link_web');
        });

        DB::table('home_sections')->orderBy('id')->each(function ($row) {
            $appBanners = $row->banner_url
                ? [['url' => $row->banner_url, 'link' => $row->banner_link]]
                : [];
            $webBanners = $row->banner_url_web
                ? [['url' => $row->banner_url_web, 'link' => $row->banner_link_web]]
                : [];

            DB::table('home_sections')->where('id', $row->id)->update([
                'banners_app' => json_encode($appBanners),
                'banners_web' => json_encode($webBanners),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('home_sections', function (Blueprint $table) {
            $table->dropColumn(['banners_app', 'banners_web']);
        });
    }
};
