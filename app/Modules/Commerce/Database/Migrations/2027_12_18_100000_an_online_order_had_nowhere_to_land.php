<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ডিজিটাল কমার্স ধাপ D2 (18 Dec 2026): অনলাইন অর্ডার।
 *
 * ⛔ এক ইঞ্জিন: মাল, দাম, পরিমাণ, মজুদ ধরা, বিল আর খাতা — সব বিক্রয় আদেশে (`sal_orders`, source = online)।
 *    এখানে কেবল অনলাইনের বাড়তি কথা: কোন দোকান, কীভাবে পৌঁছাবে (বাড়িতে / দোকান থেকে নেবে / অন্য গুদাম থেকে),
 *    কোথায় পাঠাবে, ঝুঁকি, আর হাতে দেওয়া পর্যন্ত ধাপ।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_orders')) {
            Schema::create('commerce_orders', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmor_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmor_sf_fk')->restrictOnDelete();
                $table->foreignId('sales_order_id')->constrained('sal_orders', 'id', 'cmor_so_fk')->restrictOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmor_cu_fk')->restrictOnDelete();
                /* ⓘ কোন গুদাম থেকে যাবে — দোকানের গুদামগুলোর একটা, যেখানে সব মাল আছে ([[OnlineOrders::pickWarehouse()]]) */
                $table->foreignId('warehouse_id')->constrained('inv_warehouses', 'id', 'cmor_wh_fk')->restrictOnDelete();
                /* ⓘ delivery, pickup, aisle — [[Fulfilment]] */
                $table->string('fulfilment', 12);
                /* ⓘ web, manual — ওয়েব থেকে, নাকি কর্মী হাতে লিখলেন (ফোন/কাউন্টার) */
                $table->string('channel', 8)->default('manual');
                /* ⓘ placed, ready, handed_over, cancelled — [[OnlineOrderStatus]] */
                $table->string('status', 12)->default('placed');
                $table->string('ship_name', 120)->nullable();
                $table->string('ship_phone', 20)->nullable();
                $table->string('ship_address', 500)->nullable();
                $table->string('ship_area', 120)->nullable();
                /* ⓘ দোকান থেকে নেবে বা অন্য গুদামের মাল এখানে আসবে — কোন শাখায় হাতে দেওয়া হবে */
                $table->foreignId('pickup_branch_id')->nullable()->constrained('branches', 'id', 'cmor_pb_fk')->nullOnDelete();
                /* ⓘ 0–100; কেন — চাবিগুলো (নতুন ফোন, একই ফোনে আজ অনেক অর্ডার, বড় অঙ্ক) */
                $table->unsignedTinyInteger('risk_score')->default(0);
                $table->json('risk_reasons')->nullable();
                $table->string('note', 500)->nullable();
                $table->timestamp('ready_at')->nullable();
                $table->timestamp('handed_over_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->string('cancel_reason', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmor_cby_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique('sales_order_id', 'cmor_so_uq');
                $table->index(['company_id', 'status'], 'cmor_status_ix');
                $table->index(['company_id', 'fulfilment', 'status'], 'cmor_ful_ix');
                $table->index(['company_id', 'ship_phone'], 'cmor_phone_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_orders');
    }
};
