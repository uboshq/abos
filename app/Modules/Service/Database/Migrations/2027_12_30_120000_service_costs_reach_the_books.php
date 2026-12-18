<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২০৭, ২০৮ — বাইরের মেরামতের খরচ আর কমিশনের টাকা দেওয়ার খসড়া ভাউচার (খাতায় বসে হিসাবরক্ষক পাকা করলে)।
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['svc_job_sublets', 'svc_commission_payouts'] as $table) {
            if (! Schema::hasColumn($table, 'voucher_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('voucher_id')->nullable()->index());
            }
        }
    }

    public function down(): void
    {
        foreach (['svc_job_sublets', 'svc_commission_payouts'] as $table) {
            if (Schema::hasColumn($table, 'voucher_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('voucher_id'));
            }
        }
    }
};
