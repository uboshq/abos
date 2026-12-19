<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — ধরে রাখা বিলেই প্যাকেজ/ওয়ালেট কাটা হত আর টিপের ভাউচার খাতায় বসত; ক্যাশিয়ার বিলটা ফেলে দিলে কিছুই ফিরত না
 *   (Tab3-এর review, ১৯ ডিসেম্বর ২০২৬)। এখন দুটোই বিল নিশ্চিত হলে ([[\App\Modules\Beauty\Services\BeautyCheckout::settle()]])।
 *
 * - bw_appointment_lines.prepaid_pick — "package:<id>" / "wallet:<id>": বাছাটা লেখা থাকে, কাটা নয়
 * - bw_tips.money_account_id, tip_ref — টিপের টাকা কোন খাতে আর বর্ণনার চাবি; voucher_id নিশ্চিত হলে বসে
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bw_appointment_lines', 'prepaid_pick')) {
            Schema::table('bw_appointment_lines', function (Blueprint $t): void {
                $t->string('prepaid_pick', 30)->nullable();
            });
        }
        if (! Schema::hasColumn('bw_tips', 'money_account_id')) {
            Schema::table('bw_tips', function (Blueprint $t): void {
                $t->foreignId('money_account_id')->nullable()->constrained('accounts', 'id', 'bwt_money_account_fk')->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('bw_tips', 'tip_ref')) {
            Schema::table('bw_tips', function (Blueprint $t): void {
                $t->string('tip_ref', 40)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_tips', 'money_account_id')) {
            Schema::table('bw_tips', function (Blueprint $t): void {
                $t->dropForeign('bwt_money_account_fk');
                $t->dropColumn(['money_account_id', 'tip_ref']);
            });
        }
        if (Schema::hasColumn('bw_appointment_lines', 'prepaid_pick')) {
            Schema::table('bw_appointment_lines', function (Blueprint $t): void {
                $t->dropColumn('prepaid_pick');
            });
        }
    }
};
