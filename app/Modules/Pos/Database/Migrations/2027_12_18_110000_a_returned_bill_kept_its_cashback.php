<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ক্যাশব্যাক/রেফারেলের ক্রেডিট ফেরত নেওয়া (CO/মালিক, ১৮ ডিসেম্বর ২০২৬; [[GiftCardService::clawback()]])।
 * ⓘ `ref` = কোন ঘটনায় কাটা ("cancel:12", "return:34") — এক কার্ডে এক ঘটনায় একবারই (ইউনিক)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('pos_gift_card_moves', 'ref')) {
            return;
        }
        Schema::table('pos_gift_card_moves', function (Blueprint $t): void {
            $t->string('ref', 60)->nullable();
            $t->unique(['gift_card_id', 'ref'], 'gcm_ref_once');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('pos_gift_card_moves', 'ref')) {
            return;
        }
        // ⓘ MySQL গিফট কার্ডের ফরেন কি-র নিজের সূচি ফেলে দিয়ে এই ইউনিকটাকেই ধরে রেখেছে — আগে আলাদা সূচি দিই, তারপর ফেলি।
        Schema::table('pos_gift_card_moves', function (Blueprint $t): void {
            $t->index('gift_card_id', 'gcm_card_fk');
        });
        Schema::table('pos_gift_card_moves', function (Blueprint $t): void {
            $t->dropUnique('gcm_ref_once');
            $t->dropColumn('ref');
        });
    }
};
