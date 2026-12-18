<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১১৪ — বদলি যন্ত্র (advance exchange): ওয়ারেন্টির কাজে মজুদ থেকে ভালো একটা যন্ত্র গ্রাহককে এখনই,
 *   নষ্টটা কাজে থেকে মেরামত/RMA-তে যায়। কোন পণ্য, কোন সিরিয়াল, কবে, কে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'exchange_product_id')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->foreignId('exchange_product_id')->nullable()->constrained('inv_products')->nullOnDelete();
                $t->string('exchange_serial', 60)->nullable();
                $t->dateTime('exchange_at')->nullable();
                $t->foreignId('exchange_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'exchange_product_id')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->dropConstrainedForeignId('exchange_product_id');
                $t->dropConstrainedForeignId('exchange_by');
                $t->dropColumn(['exchange_serial', 'exchange_at']);
            });
        }
    }
};
