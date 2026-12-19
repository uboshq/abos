<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি একাডেমি (Tab2-এর review, CO ১৯ ডিসেম্বর):
 *   - কোর্সের ভ্যাটের হার (bw_courses.vat_rate_id) — সেবার মতো; না থাকলে ভ্যাট নেই। আদায়ের ভ্যাটের ভাগ আদায়ের সারিতে (vat)।
 *   - আদায়ের চাবি (idempotency_key) — ফর্মে দুবার চাপলে একটাই আদায়।
 *   - ছেড়ে যাওয়া ছাত্রের অগ্রিম: ফেরত (booked_to = refund, ঋণাত্মক) বা বাজেয়াপ্ত — আয়ে আর আপনা-আপনি যায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bw_courses', function (Blueprint $t) {
            if (! Schema::hasColumn('bw_courses', 'vat_rate_id')) {
                $t->unsignedBigInteger('vat_rate_id')->nullable();
            }
        });
        Schema::table('bw_enrolment_payments', function (Blueprint $t) {
            if (! Schema::hasColumn('bw_enrolment_payments', 'vat')) {
                $t->decimal('vat', 18, 4)->default(0);
            }
            if (! Schema::hasColumn('bw_enrolment_payments', 'idempotency_key')) {
                $t->string('idempotency_key', 64)->nullable();
            }
        });
        // ⓘ পরের migration (190000) এই সূচি নিজের পাহারায় তুলে দেয়
        if (! Schema::hasIndex('bw_enrolment_payments', 'bwacp_key_uq') && ! Schema::hasIndex('bw_enrolment_payments', 'bwacp_enrol_key_uq')) {
            Schema::table('bw_enrolment_payments', function (Blueprint $t) {
                $t->unique(['company_id', 'idempotency_key'], 'bwacp_key_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::table('bw_enrolment_payments', function (Blueprint $t) {
            if (Schema::hasColumn('bw_enrolment_payments', 'idempotency_key')) {
                $t->dropUnique('bwacp_key_uq');
                $t->dropColumn(['idempotency_key', 'vat']);
            }
        });
        Schema::table('bw_courses', function (Blueprint $t) {
            if (Schema::hasColumn('bw_courses', 'vat_rate_id')) {
                $t->dropColumn('vat_rate_id');
            }
        });
    }
};
