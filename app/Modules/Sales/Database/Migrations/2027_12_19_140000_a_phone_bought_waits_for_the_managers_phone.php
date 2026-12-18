<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ পুরনো কেনা ম্যানেজারের মোবাইলে অনুমোদনের অপেক্ষায় (নমুনা s4; CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ কাগজটা আগে বসে, অবস্থা `waiting` — পিস, মজুদ, খাতা আর টাকা কিছুই নড়ে না। সই এলে কাউন্টার শেষ করে
 *   ([[TradeInService::finishWaiting()]])। ততক্ষণ IMEI দুটো আর ড্রয়ারের খাতা এই ঘরে থাকে — পিস তখনো খাতায় নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sal_trade_ins', 'held_input')) {
            Schema::table('sal_trade_ins', function (Blueprint $t): void {
                // ⓘ {imei, imei2, till_account_id} — শেষ হলে খালি হয়
                $t->json('held_input')->nullable()->after('pay_ref');
            });
        }
    }

    public function down(): void
    {
        Schema::table('sal_trade_ins', function (Blueprint $t): void {
            $t->dropColumn('held_input');
        });
    }
};
