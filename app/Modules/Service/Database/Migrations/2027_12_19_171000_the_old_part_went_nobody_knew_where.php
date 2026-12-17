<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৪২ (১৯ ডিসেম্বর ২০২৬) — বদলানো পুরনো যন্ত্রাংশের কী হলো: গ্রাহককে ফেরত, ব্র্যান্ডের দাবির জন্য রাখা, নাকি ফেলে দেওয়া।
 *   ⛔ আগে কোথাও লেখা থাকত না — গ্রাহক "আমার পুরনো ডিসপ্লে কই" জিজ্ঞেস করলে উত্তর ছিল না, দাবির মাল হারাত।
 *   ⓘ `null` = লেখা হয়নি (আগের সারিগুলো)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_quote_lines', 'old_part')) {
            return;
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->string('old_part', 12)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_quote_lines', 'old_part')) {
            return;
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->dropColumn('old_part');
        });
    }
};
