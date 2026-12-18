<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ রেস্টুরেন্টের অর্ডার (খোলা হিসাব) আর তার লাইন (মালিক, ১৭ ডিসেম্বর ২০২৬; [[RestaurantOrders]])।
 *
 * ⓘ পথ: খোলা → (লাইন রান্নাঘরে, `fired_at`) → বিলে তোলা (`sales_invoice_id` = কাউন্টারে পাঠানো রাখা বিল) → টাকা নেওয়া
 *   (বিল পাকা হলে) — বা বাতিল। টাকা, খাতা, মজুদ সব আগের মতো কাউন্টারের বিলেই; এখানে কেবল টেবিলের হিসাব।
 * ⓘ ডেলিভারির ঘর এখানেই (ঠিকানা, রাইডার, কখন বেরোল/পৌঁছাল) — ডেলিভারি অর্ডার আলাদা জিনিস নয়, অর্ডারের একটা পথ।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rest_orders')) {
            Schema::create('rest_orders', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->string('order_no', 20)->nullable();
                $table->string('kind', 10)->default('dine_in');
                $table->foreignId('table_id')->nullable()->constrained('rest_tables')->nullOnDelete();
                $table->unsignedSmallInteger('covers')->default(1);
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->string('guest_name', 80)->nullable();
                $table->string('guest_phone', 30)->nullable();
                $table->foreignId('waiter_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('menu_card_id')->nullable()->constrained('rest_menu_cards')->nullOnDelete();
                $table->string('status', 10)->default('open');
                $table->string('note', 300)->nullable();
                $table->string('delivery_address', 500)->nullable();
                $table->string('rider_name', 80)->nullable();
                $table->string('rider_phone', 30)->nullable();
                $table->string('delivery_state', 12)->nullable();
                $table->timestamp('dispatched_at')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->foreignId('sales_invoice_id')->nullable()->constrained('sal_invoices')->nullOnDelete();
                $table->timestamp('billed_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->string('cancel_reason', 300)->nullable();
                $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'order_no'], 'rest_orders_no_unique');
                $table->index(['company_id', 'branch_id', 'status'], 'rest_orders_status_idx');
                $table->index(['company_id', 'sales_invoice_id'], 'rest_orders_invoice_idx');
            });
        }

        if (! Schema::hasTable('rest_order_lines')) {
            Schema::create('rest_order_lines', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('order_id')->constrained('rest_orders')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products')->restrictOnDelete();
                $table->decimal('qty', 18, 4);
                $table->decimal('rate', 18, 4);
                $table->unsignedTinyInteger('course')->default(1);
                $table->string('note', 120)->nullable();
                $table->timestamp('fired_at')->nullable();
                $table->timestamp('voided_at')->nullable();
                $table->string('void_reason', 200)->nullable();
                $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['order_id', 'voided_at'], 'rest_order_lines_order_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rest_order_lines');
        Schema::dropIfExists('rest_orders');
    }
};
