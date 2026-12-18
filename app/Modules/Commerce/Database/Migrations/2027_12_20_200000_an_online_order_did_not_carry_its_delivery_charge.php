<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ডিজিটাল কমার্স D4 (20 Dec 2026): হোম ডেলিভারির অর্ডারে জোনের চার্জ — অর্ডার নেওয়ার মুহূর্তের অঙ্ক, পরে জোনের চার্জ বদলালেও এটা বদলায় না।
 *
 * ⓘ বিলে যায় বিক্রয়ের নিজের `freight_charge` ঘরে, প্রথম বিলে একবার ([[SalesInvoiceService::orderFreight()]]); বাকির হিসাবে
 *    যোগ হয় ([[OnlinePayments::due()]]), তাই আগাম টাকা আর COD দুটোতেই চার্জসহ।
 * ⓘ পুরনো অর্ডারে 0 — কিছুই বদলায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_orders', 'zone_id')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->foreignId('zone_id')->nullable()->after('ship_area')->constrained('commerce_delivery_zones', 'id', 'cmor_zn_fk')->nullOnDelete();
                $table->decimal('delivery_charge', 18, 4)->default(0)->after('zone_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->dropForeign('cmor_zn_fk');
            $table->dropColumn(['zone_id', 'delivery_charge']);
        });
    }
};
