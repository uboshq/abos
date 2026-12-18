<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ডিজিটাল কমার্স D2-২ (18 Dec 2026): পেমেন্ট লিংক।
 *
 * ⓘ পেমেন্ট লিংক = অর্ডারের একটা গোপন ঠিকানা (`pay_token`); ক্রেতা ওখানে অর্ডার, অবস্থা আর মোট অঙ্ক দেখেন। টাকা নেওয়ার
 *    পথ (SSLCommerz, bKash, Nagad, কিস্তি) D3-এ — তখন এই লিংকেই বসবে।
 * ⛔ এক ইঞ্জিন: API চাবি আর webhook-এর নিজের টেবিল এখানে নেই — কোম্পানির "সংযোগ"-এর [[CompanyApiKey]] (scope `commerce`)
 *    আর [[CompanyWebhook]] (ঘটনা `online_order.*`) দিয়েই চলে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_orders', 'pay_token')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->string('pay_token', 48)->nullable()->after('status');
                /* ⓘ unpaid, paid, refunded — D3 পর্যন্ত কেবল unpaid (ক্যাশ অন ডেলিভারি) */
                $table->string('payment_state', 12)->default('unpaid')->after('pay_token');
                $table->unique('pay_token', 'cmor_pay_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->dropUnique('cmor_pay_uq');
            $table->dropColumn(['pay_token', 'payment_state']);
        });
    }
};
