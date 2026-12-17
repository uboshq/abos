<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বদল/পুরনো কেনার কাগজে কাউন্টারের অবস্থার যাচাই (পর্দা, বডি, ব্যাটারি %, ক্যামেরা, চার্জিং, বাক্স) আর ফোনটা কোথাকার
 *   (আমাদের বিক্রি — কোন বিল / বাইরের কেনা) — নমুনা v2 s3 (মালিক, ১৮ ডিসেম্বর ২০২৬)।
 * ⓘ ছবিগুলো সংযুক্তির খাতায় ([[AttachmentEngine]], entity trade_in) — এখানে নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sal_trade_ins', function (Blueprint $t): void {
            $t->json('condition_checks')->nullable()->after('accessories');
            $t->string('origin_bill_no', 40)->nullable()->after('condition_checks');
        });
    }

    public function down(): void
    {
        Schema::table('sal_trade_ins', function (Blueprint $t): void {
            $t->dropColumn(['condition_checks', 'origin_bill_no']);
        });
    }
};
