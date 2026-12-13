<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিলে সাপ্লায়ারের চালান নম্বর — 12 Dec 2026, মালিকের "ওকে" দেওয়া ক্রয় কাউন্টার (নমুনা পর্দা 2: "সাপ্লায়ারের চালান নম্বর")।
 *
 * ⓘ মাল গ্রহণের কাগজে (`pur_receipts.supplier_challan_no`) ঘরটা আগে থেকেই ছিল; সরাসরি ক্রয়ে গ্রহণের কাগজ আলাদা হয় না, বিলটাই
 *   সব — তাই একই নাম, একই দৈর্ঘ্য (64) বিলে। ⓘ ঐচ্ছিক, পুরনো সারি যেমন ছিল।
 * ⓘ একই সাপ্লায়ারের একই চালান দ্বিতীয় বিলে এলে সতর্ক করা হয়, থামানো নয় ([[PurchaseBillService::challanSeenBefore()]]) —
 *   এক চালানের মাল দুই বিলে ভাগ হওয়া হয়, কিন্তু দেখে নেওয়া দরকার। খোঁজার সূচি তাই সাপ্লায়ার + চালান।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pur_bills', function (Blueprint $table) {
            $table->string('supplier_challan_no', 64)->nullable()->after('supplier_bill_no');
            $table->index(['supplier_id', 'supplier_challan_no'], 'pur_bills_supplier_challan');
        });
    }

    public function down(): void
    {
        // ⛔ MySQL নিজে বানানো supplier_id-এর FK সূচিটা চুপচাপ ফেলে দেয়, যখন (supplier_id, চালান) সূচি এসে সেই কাজ নিতে পারে —
        //   তখন এই সূচি মোছা যায় না ("1553 needed in a foreign key constraint"; Mac cand, TwoCountersRaceTest-এর rollback)।
        //   ⭐ তাই আগে supplier_id-এর নিজের সূচি ফিরিয়ে দেওয়া, তারপর মোছা।
        $plain = Schema::hasIndex('pur_bills', ['supplier_id']);

        Schema::table('pur_bills', function (Blueprint $table) use ($plain) {
            if (! $plain) {
                $table->index('supplier_id');
            }
            $table->dropIndex('pur_bills_supplier_challan');
            $table->dropColumn('supplier_challan_no');
        });
    }
};
