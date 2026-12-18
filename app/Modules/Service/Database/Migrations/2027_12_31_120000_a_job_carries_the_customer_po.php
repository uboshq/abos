<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২৩৩ — প্রতিষ্ঠানের গ্রাহকের ক্রয়াদেশ নম্বর (ServiceTitan / RepairShopr-এর "customer PO"):
 *   অফিসের যন্ত্র সারাতে দিলে তারা PO নম্বর দেয়; কাজে লেখা থাকে, কোটেশনে ছাপা হয়, নম্বর দিয়ে কাজ খোঁজা যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'customer_po')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->string('customer_po', 40)->nullable();
                $t->index(['company_id', 'customer_po'], 'svc_job_customer_po');
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t) {
            $t->dropIndex('svc_job_customer_po');
            $t->dropColumn('customer_po');
        });
    }
};
