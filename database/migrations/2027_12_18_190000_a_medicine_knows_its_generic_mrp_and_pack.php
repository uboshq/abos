<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ওষুধের পণ্যের তথ্য (অ্যাপোলোর ফার্মেসি কাউন্টার, মালিক ১৮ ডিসেম্বর ২০২৬; [[CounterFeatures]] PHARMACY):
 * - `generic_name`, `strength` — জেনেরিক বোতাম: একই জেনেরিকের কম দামের ব্র্যান্ড আগে (১৩)
 * - `mrp`, `old_mrp`, `mrp_changed_on` — পুরনো/নতুন MRP (১৫); MRP বদলালে আগেরটা নিজে থেকে `old_mrp`-এ যায় ([[Product::booted()]])
 * - `rx_required` — নিয়ন্ত্রিত ওষুধ: প্রেসক্রিপশন ছাড়া বিক্রি নয় (১৪)
 * - `pack_size` — এক পাতায় কয়টা: পাতা/খুচরা বিক্রি (১৬)
 * ⓘ সব ঘর ফাঁকা-যোগ্য — অন্য দোকানের পণ্যে কিছু বদলায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('inv_products', 'generic_name')) {
            Schema::table('inv_products', function (Blueprint $table): void {
                $table->string('generic_name', 160)->nullable()->after('name_bn')->index();
                $table->string('strength', 60)->nullable()->after('generic_name');
                $table->decimal('mrp', 18, 4)->nullable()->after('strength');
                $table->decimal('old_mrp', 18, 4)->nullable()->after('mrp');
                $table->date('mrp_changed_on')->nullable()->after('old_mrp');
                $table->boolean('rx_required')->default(false)->after('mrp_changed_on');
                $table->unsignedSmallInteger('pack_size')->nullable()->after('rx_required');
            });
        }
    }

    public function down(): void
    {
        Schema::table('inv_products', function (Blueprint $table): void {
            $table->dropIndex(['generic_name']);
            $table->dropColumn(['generic_name', 'strength', 'mrp', 'old_mrp', 'mrp_changed_on', 'rx_required', 'pack_size']);
        });
    }
};
