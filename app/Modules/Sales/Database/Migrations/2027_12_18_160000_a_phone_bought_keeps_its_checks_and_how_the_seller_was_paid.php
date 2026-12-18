<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ পুরনো কেনা — নমুনা s4-এর ঘরগুলো (মালিকের ok করা গ্যাজেট কাউন্টারের নমুনা, ১১ ডিসেম্বর ২০২৬; CO ১৮ ডিসেম্বর ২০২৬)।
 *
 * ⛔ আগে কাগজে শুধু দাম থাকত — ১২টা অবস্থার যাচাইয়ের উত্তর, বিক্রেতা কত চেয়েছিলেন, আর টাকা কোন পথে গেল (ড্রয়ার,
 *   MFS, ব্যাংক, না পাওনা হিসেবে রাখা) লেখা থাকত না। পরে "কেন এত দাম" বা "টাকা কোথায় গেল" জিজ্ঞেস করলে উত্তর ছিল না।
 * ⓘ ছবিগুলো (NID, বিক্রেতার মুখ, ফোনের সামনে/পেছনে/ব্যাটারি) কলামে নয় — AttachmentEngine-এ, এই কাগজের নামে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sal_trade_ins', 'asked_price')) {
            Schema::table('sal_trade_ins', function (Blueprint $t): void {
                $t->decimal('asked_price', 18, 4)->nullable()->after('price');
                // ⓘ প্রশ্নের চাবি => উত্তর ([[BuyBackChecks]]); বদলের কাগজে এখনো খালি
                $t->json('checks')->nullable()->after('accessories');
                // ⓘ cash · mfs · bank · credit — বদলে খালি (টাকা যায় না, বিলে কাটা)
                $t->string('pay_by', 12)->nullable()->after('voucher_id');
                $t->foreignId('pay_method_id')->nullable()->after('pay_by')->constrained('mdm_payment_methods')->nullOnDelete();
                $t->string('pay_ref', 60)->nullable()->after('pay_method_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('sal_trade_ins', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('pay_method_id');
            $t->dropColumn(['asked_price', 'checks', 'pay_by', 'pay_ref']);
        });
    }
};
