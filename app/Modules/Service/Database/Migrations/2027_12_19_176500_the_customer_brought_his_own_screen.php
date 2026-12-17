<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৫ (১৯ ডিসেম্বর ২০২৬) — গ্রাহকের আনা যন্ত্রাংশ (RepairDesk-এর "customer supplied part"):
 *   দাম নেই, মজুদ থেকে কাটে না, যন্ত্রাংশে দোকানের ওয়ারেন্টি নেই — কোটেশন, ছাপা আর ট্র্যাক পাতায় লেখা থাকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_quote_lines', 'customer_supplied')) {
            return;
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->boolean('customer_supplied')->default(false);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_quote_lines', 'customer_supplied')) {
            return;
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->dropColumn('customer_supplied');
        });
    }
};
