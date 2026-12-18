<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৫০ — অর্ডার একজন কর্মীকে দেওয়া (Shopify/Magento order assignment) আর "আমার অর্ডার" ছাঁকনি।
 * ⓘ assigned_to খালি = কেউ নয়; কোনো বাহ্যিক চাবি নয় (ব্যবহারকারী মুছলেও অর্ডারের ইতিহাস থাকে)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_orders', 'assigned_to')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->unsignedBigInteger('assigned_to')->nullable()->index();
                $table->timestamp('assigned_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_orders', 'assigned_to')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->dropIndex(['assigned_to']);
                $table->dropColumn(['assigned_to', 'assigned_at']);
            });
        }
    }
};
