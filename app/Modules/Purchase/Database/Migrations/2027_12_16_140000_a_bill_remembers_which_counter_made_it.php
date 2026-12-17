<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিল কোন কাউন্টারে জন্মাল — মালিক, ১৬ ডিসেম্বর ২০২৬: দুই কাউন্টার, দুই নাম, দুই তালিকা।
 *   `store_counter` = রিটেইল ম্যানেজমেন্টের "সরাসরি ক্রয়" (দোকান), `direct` = ক্রয় মডিউলের "সরাসরি মাল গ্রহণ" (ডিপো/ডিলার)।
 * ⓘ খালি = আদেশ বা মাল গ্রহণ থেকে আসা বিল, আর এই ঘরের আগের সারি — যেমন ছিল, কোনো পুরনো সারি বদলানো হয়নি।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pur_bills', function (Blueprint $table) {
            $table->string('entry_channel', 20)->nullable()->after('supplier_challan_no');
            $table->index(['company_id', 'entry_channel'], 'pur_bills_entry_channel');
        });
    }

    public function down(): void
    {
        Schema::table('pur_bills', function (Blueprint $table) {
            $table->dropIndex('pur_bills_entry_channel');
            $table->dropColumn('entry_channel');
        });
    }
};
