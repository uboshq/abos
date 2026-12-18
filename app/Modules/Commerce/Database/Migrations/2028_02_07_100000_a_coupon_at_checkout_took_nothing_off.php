<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৭০ — চেকআউটের কুপনে কত কাটল ([[OrderCoupons]]); ক্রেতার পাওনা থেকে বাদ ([[OnlinePayments::due()]])। ⛔ ->after() নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_orders', 'coupon_discount')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->decimal('coupon_discount', 18, 4)->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_orders', 'coupon_discount')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->dropColumn('coupon_discount');
            });
        }
    }
};
