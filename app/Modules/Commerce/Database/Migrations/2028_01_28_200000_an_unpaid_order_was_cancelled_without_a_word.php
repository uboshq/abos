<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৪৩ — টাকা না আসা অর্ডারে বাতিলের আগে একবার মনে করানো হলো কখন ([[UnpaidOrderCancels::remindDue()]])।
 * ⛔ পুরনো অর্ডারে মান বসানো হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_orders', 'unpaid_reminded_at')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->timestamp('unpaid_reminded_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_orders', 'unpaid_reminded_at')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->dropColumn('unpaid_reminded_at');
            });
        }
    }
};
