<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ফ্রি ডেলিভারির নিয়ম (Shopify free shipping over X, BigCommerce free shipping threshold, Magento free shipping min subtotal)।
 * ⛔ মালিকের নিয়ম — যেকোনো ছাড়ে সই: নিয়ম চালু বা অঙ্ক বদল সইয়ের ইঞ্জিনে ([[FreeDelivery::submit()]]); সই না হওয়া পর্যন্ত খসড়া।
 * ⓘ কোনো দোকানে সই হওয়া নিয়ম না থাকলে ফ্রি ডেলিভারি নেই (ডিফল্ট); ⛔ মাইগ্রেশন কোনো নিয়ম বসায় না।
 * ⓘ অর্ডারে কোন নিয়মে আর কত চার্জ ছাড়া হলো — free_delivery_rule_id, delivery_waived।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_free_delivery_rules')) {
            Schema::create('commerce_free_delivery_rules', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmfd_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmfd_sf_fk')->cascadeOnDelete();
                $table->decimal('min_goods', 18, 4);
                $table->string('status', 12)->default('draft');
                $table->unsignedBigInteger('approval_id')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmfd_by_fk')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'storefront_id', 'status'], 'cmfd_shop_status_ix');
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'free_delivery_rule_id')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->unsignedBigInteger('free_delivery_rule_id')->nullable();
                $table->decimal('delivery_waived', 18, 4)->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_orders', 'free_delivery_rule_id')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->dropColumn(['free_delivery_rule_id', 'delivery_waived']);
            });
        }

        Schema::dropIfExists('commerce_free_delivery_rules');
    }
};
