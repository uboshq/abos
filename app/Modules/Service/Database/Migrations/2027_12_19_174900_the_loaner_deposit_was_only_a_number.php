<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৪৯ (মালিক, ১৯ ডিসেম্বর ২০২৬: "লুনারের জামানত তোমার পরামর্শ মতো করো")
 *   — লোনারের জামানত খাতায়: নেওয়ার সময় ডেবিট নগদ / ক্রেডিট ২১৫৬ গ্রাহকের জামানত (দায়, আয় নয়);
 *     ফেরতে উল্টো; যন্ত্র নষ্ট হলে জামানত রাখা হয়: ডেবিট ২১৫৬ / ক্রেডিট ৪৩০০ অন্যান্য আয় ([[JobLogistics]])।
 *   ⛔ আগে জামানত কেবল একটা অঙ্ক ছিল — টাকা হাতে এল কি না, ফেরত গেল কি না, খাতায় কোথাও ছিল না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_loaner_issues', 'deposit_voucher_id')) {
            return;
        }
        Schema::table('svc_loaner_issues', function (Blueprint $table) {
            $table->unsignedBigInteger('money_account_id')->nullable();
            $table->unsignedBigInteger('deposit_voucher_id')->nullable();
            $table->unsignedBigInteger('settle_voucher_id')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_loaner_issues', 'deposit_voucher_id')) {
            return;
        }
        Schema::table('svc_loaner_issues', function (Blueprint $table) {
            $table->dropColumn(['money_account_id', 'deposit_voucher_id', 'settle_voucher_id']);
        });
    }
};
