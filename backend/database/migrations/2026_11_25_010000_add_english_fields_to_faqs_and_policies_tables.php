<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('faqs', function (Blueprint $table) {
            $table->text('question_en')->nullable()->after('question');
            $table->text('answer_en')->nullable()->after('answer');
        });

        Schema::table('policies', function (Blueprint $table) {
            // sections (JSON) already carries heading/body per item — the
            // English text goes into the same array as heading_en/body_en
            // keys per section (no schema change needed there, handled at
            // the application layer by Policy model/PolicyResource), so
            // only the top-level title needs a real column here.
            $table->string('title_en')->nullable()->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('faqs', function (Blueprint $table) {
            $table->dropColumn(['question_en', 'answer_en']);
        });

        Schema::table('policies', function (Blueprint $table) {
            $table->dropColumn('title_en');
        });
    }
};
