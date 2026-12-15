<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ হাতে পয়েন্ট যোগ/বিয়োগের কারণ (মালিক, ১৫ ডিসেম্বর ২০২৬, পয়েন্ট-মেম্বারশিপের নমুনা "ওকে")।
 * ⓘ খাতার সারি বদলানো যায় না, তাই কারণটা সারির সাথেই — ছয় মাস পরে "কেন বাড়ল" খুঁজলে এটাই দেখায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotion_loyalty_entries', function (Blueprint $table) {
            $table->string('note', 255)->nullable()->after('source_id');
        });
    }

    public function down(): void
    {
        Schema::table('promotion_loyalty_entries', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};
