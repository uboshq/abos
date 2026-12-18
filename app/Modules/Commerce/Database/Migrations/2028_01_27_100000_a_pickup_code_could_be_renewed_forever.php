<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৩২-এর রিভিউ (abos-64) — ভুল কোডে নতুন কোড দিনে বড়জোর [[PickupCodes::MAX_RENEWALS_PER_DAY]] বার; তারপর সেদিন বন্ধ।
 * ⓘ গোনা দিনপ্রতি — renewed_on আজ না হলে আবার শূন্য থেকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_orders', 'pickup_code_renewals')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->unsignedTinyInteger('pickup_code_renewals')->default(0);
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'pickup_code_renewed_on')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->date('pickup_code_renewed_on')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['pickup_code_renewed_on', 'pickup_code_renewals'] as $column) {
            if (Schema::hasColumn('commerce_orders', $column)) {
                Schema::table('commerce_orders', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
