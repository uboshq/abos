<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৪৬ — ক্রেতা পাঠানোর আগে নিজের ঠিকানা আর ফোন ঠিক করেন (Shopify "edit shipping address", Magento order address edit)।
 * ⓘ দোকানপিছু সুইচ, ডিফল্ট বন্ধ; ⛔ মাইগ্রেশন কোনো দোকানে সুইচ চালু করে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'buyer_address_edit')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('buyer_address_edit')->default(false);
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'address_changes')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->unsignedTinyInteger('address_changes')->default(0);
                $table->timestamp('address_changed_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_orders', 'address_changes')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->dropColumn(['address_changes', 'address_changed_at']);
            });
        }

        if (Schema::hasColumn('commerce_storefronts', 'buyer_address_edit')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('buyer_address_edit');
            });
        }
    }
};
