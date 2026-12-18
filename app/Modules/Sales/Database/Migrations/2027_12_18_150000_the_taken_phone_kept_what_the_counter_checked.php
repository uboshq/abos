<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বদলের কাগজে ফোনটা কোথাকার — আমাদের বিক্রি হলে মূল বিলের নম্বর (নমুনা v2 s3; মালিক, ১৮ ডিসেম্বর ২০২৬)।
 * ⓘ অবস্থার যাচাই পুরনো কেনার একই `checks` ঘরে (fe/counter-buy-s4-এর মাইগ্রেশন)।
 * ⓘ ছবিগুলো সংযুক্তির খাতায় ([[AttachmentEngine]], entity trade_in) — এখানে নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sal_trade_ins', 'origin_bill_no')) {
            Schema::table('sal_trade_ins', function (Blueprint $t): void {
                $t->string('origin_bill_no', 40)->nullable()->after('accessories');
            });
        }
    }

    public function down(): void
    {
        Schema::table('sal_trade_ins', function (Blueprint $t): void {
            $t->dropColumn('origin_bill_no');
        });
    }
};
