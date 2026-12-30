<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * এক চুক্তির এক মাসের ভাড়া একবারই — ডাটাবেজও বলে (অডিট ২৭ সেপ্টেম্বর, ৩০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ আগের চাবি `fin_rental_adj_month_unique`-এ `deleted_at` ছিল। চালু সারিতে ওটা NULL, আর NULL কখনো NULL-এর সমান নয় —
 * তাই চাবিটা একটা চালু সারিও আটকাত না। পাহারা ছিল কেবল কোডের তালা ([[RentalContractService::adjustMonth()]]), সেটা থাকল।
 *
 * ⓘ `live_month` ডাটাবেজের নিজের গড়া ঘর: চালু সারিতে মাস, মোছা সারিতে NULL — তাই ভাউচার বাতিল হয়ে সারি মুছলে মাসটা আবার
 * দেওয়া যায় ([[UndoThePaperOfACancelledVoucher]])। ছাঁচ: `pur_…live_ref` (MariaDB আর MySQL দুটোতেই চলে)।
 * ⛔ পুরনো চাবিটা যায়: চালু সারি আটকাত না, উল্টো একই সেকেন্ডে মোছা দুই সারিতে (বাতিল, আবার দেওয়া, আবার বাতিল) বাতিলটাই থামাত।
 *
 * ⓘ কোনো সারি বদলায় না; একই মাস দুইবার আগে থেকে থাকলে সূচক বসে না, মাইগ্রেশন থামে — টাকার সারি নিজে থেকে মোছা হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('fin_rental_adjustments', 'live_month')) {
            Schema::table('fin_rental_adjustments', function (Blueprint $table): void {
                $table->date('live_month')->nullable()->storedAs('CASE WHEN `deleted_at` IS NULL THEN `for_month` END');
            });
        }

        if (! Schema::hasIndex('fin_rental_adjustments', 'fin_rental_adj_live_month')) {
            Schema::table('fin_rental_adjustments', function (Blueprint $table): void {
                $table->unique(['rental_contract_id', 'live_month'], 'fin_rental_adj_live_month');
            });
        }

        // ⓘ নতুনটা বসার পরে — `rental_contract_id`-এর বিদেশি চাবির একটা সূচক সবসময় লাগে
        if (Schema::hasIndex('fin_rental_adjustments', 'fin_rental_adj_month_unique')) {
            Schema::table('fin_rental_adjustments', function (Blueprint $table): void {
                $table->dropUnique('fin_rental_adj_month_unique');
            });
        }
    }

    public function down(): void
    {
        // ⓘ পুরনোটা আগে ফেরে, নাহলে বিদেশি চাবির কোনো সূচক থাকত না
        if (! Schema::hasIndex('fin_rental_adjustments', 'fin_rental_adj_month_unique')) {
            Schema::table('fin_rental_adjustments', function (Blueprint $table): void {
                $table->unique(['rental_contract_id', 'for_month', 'deleted_at'], 'fin_rental_adj_month_unique');
            });
        }

        Schema::table('fin_rental_adjustments', function (Blueprint $table): void {
            $table->dropUnique('fin_rental_adj_live_month');
        });
        Schema::table('fin_rental_adjustments', function (Blueprint $table): void {
            $table->dropColumn('live_month');
        });
    }
};
