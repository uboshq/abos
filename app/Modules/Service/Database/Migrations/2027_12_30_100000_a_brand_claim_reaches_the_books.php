<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২০১ — ব্র্যান্ডের ওয়ারেন্টি দাবির যে টাকা এল, তার রসিদের খসড়া ভাউচার (খাতায় বসে হিসাবরক্ষক পাকা করলে)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'claim_voucher_id')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->unsignedBigInteger('claim_voucher_id')->nullable()->index());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'claim_voucher_id')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->dropColumn('claim_voucher_id'));
        }
    }
};
