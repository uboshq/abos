<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৯৪ — দামের তালিকার কাজে যন্ত্রাংশের কিট: মূল যন্ত্রাংশের বাইরে আরও কয়েকটা, সংখ্যাসহ
 *   (json: [{product_id, qty}]; [[PriceItem::partLines()]])। কাজটা বাছলে সবগুলো একসাথে কোটেশনে বসে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_price_items', 'kit')) {
            return;
        }
        Schema::table('svc_price_items', function (Blueprint $table) {
            $table->json('kit')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_price_items', 'kit')) {
            return;
        }
        Schema::table('svc_price_items', function (Blueprint $table) {
            $table->dropColumn('kit');
        });
    }
};
