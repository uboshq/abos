<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⛔ গ্রহণের ছাদ (ব্যবসার নিয়ম ভাঙার খোঁজ, ২৩ ডিসেম্বর ২০২৬) — আদেশের নিজের "পরিকল্পনার ওপরে কত %" (SAP-এর over-delivery
 *   tolerance আদেশে)। ফাঁকা = কোম্পানির সেটিং `production.over_receipt_percent` ([[ProductionOrders::overReceiptPercent()]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('prd_orders') && ! Schema::hasColumn('prd_orders', 'over_receipt_percent')) {
            Schema::table('prd_orders', function (Blueprint $table): void {
                $table->unsignedTinyInteger('over_receipt_percent')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('prd_orders', 'over_receipt_percent')) {
            Schema::table('prd_orders', function (Blueprint $table): void {
                $table->dropColumn('over_receipt_percent');
            });
        }
    }
};
