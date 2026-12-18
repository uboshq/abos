<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ টাকা-২ (CO, কমার্স রিভিউ ৪) — অর্ডার আগেই শোধ (কার্ডে বা অন্য চেষ্টায়), তারপর গেটওয়ের টাকা এল: টাকা সত্যি, তাই বসে;
 *   বাড়তিটা এখানে লেখা থাকে, কর্মী ফেরত দেন।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_payments', 'overpaid')) {
            Schema::table('commerce_payments', function (Blueprint $t) {
                $t->decimal('overpaid', 14, 4)->nullable()->after('receipt_voucher_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_payments', 'overpaid')) {
            Schema::table('commerce_payments', function (Blueprint $t) {
                $t->dropColumn('overpaid');
            });
        }
    }
};
