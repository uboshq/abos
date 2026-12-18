<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ১৭ — হাতে পাওয়ার কয়েক দিন পরে ক্রেতাকে একবার রিভিউ চাওয়া (Shopify/BigCommerce-এর "review request"-এর মতো)।
 * এক অর্ডারে একবারই — এই সারিটাই তার প্রমাণ ([[ReviewAsks]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_review_asks')) {
            Schema::create('commerce_review_asks', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmra_co_fk')->cascadeOnDelete();
                $table->foreignId('online_order_id')->constrained('commerce_orders', 'id', 'cmra_or_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmra_cu_fk')->cascadeOnDelete();
                /* ⓘ sent = SMS গেছে; skipped = সম্মতি নেই বা রিভিউ বাকি নেই (আবার দেখা হয় না) */
                $table->string('outcome', 12);
                $table->timestamps();

                $table->unique('online_order_id', 'cmra_or_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_review_asks');
    }
};
