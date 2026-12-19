<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি ফ্র্যাঞ্চাইজ (Tab2-এর review, CO ১৯ ডিসেম্বর): সাব-ফ্র্যাঞ্চাইজির রয়্যালটির ওপরের স্তরের ভাগ (মাস্টার → হেড-অফিস) এখন দুই খাতায় —
 *   মাস্টারের খাতায় খরচ আর পাওনা, হেড-অফিসের খাতায় আয়। দুই ভাউচারের id রানে।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bw_royalty_runs', function (Blueprint $t) {
            if (! Schema::hasColumn('bw_royalty_runs', 'master_voucher_id')) {
                $t->foreignId('master_voucher_id')->nullable()->constrained('vouchers', 'id', 'bwfrr_master_voucher_fk')->nullOnDelete();
            }
            if (! Schema::hasColumn('bw_royalty_runs', 'head_office_voucher_id')) {
                $t->foreignId('head_office_voucher_id')->nullable()->constrained('vouchers', 'id', 'bwfrr_hq_voucher_fk')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('bw_royalty_runs', function (Blueprint $t) {
            if (Schema::hasColumn('bw_royalty_runs', 'master_voucher_id')) {
                $t->dropForeign('bwfrr_master_voucher_fk');
                $t->dropForeign('bwfrr_hq_voucher_fk');
                $t->dropColumn(['master_voucher_id', 'head_office_voucher_id']);
            }
        });
    }
};
