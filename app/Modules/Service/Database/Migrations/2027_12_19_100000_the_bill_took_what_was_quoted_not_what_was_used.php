<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪ (১৯ ডিসেম্বর ২০২৬) — কোটেশনের যন্ত্রাংশ বনাম সত্যিই লাগা যন্ত্রাংশ।
 *   ⛔ আগে বিল আর ওয়ারেন্টির মাল-খরচ সবসময় কোটেশনের সংখ্যায় — দুটো ধরা হয়ে একটা লাগলেও গ্রাহক দুটোর দাম দিতেন,
 *   আর মজুদ থেকে দুটো কাটা যেত। ⓘ `null` = কোটেশনের সংখ্যাই লেগেছে (আগের সারিগুলো যেমন ছিল তেমনই থাকে)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_quote_lines', 'used_qty')) {
            return; // ⓘ আবার চালালে ভাঙে না
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->decimal('used_qty', 15, 4)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_quote_lines', 'used_qty')) {
            return;
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->dropColumn('used_qty');
        });
    }
};
