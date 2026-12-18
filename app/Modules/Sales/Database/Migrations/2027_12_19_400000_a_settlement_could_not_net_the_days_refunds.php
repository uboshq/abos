<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ settlement কাগজে "এই দিনের ফেরত" — গেটওয়ে (SSLCommerz, bKash, Stripe-এর payout-এর মতো) ফেরত কেটে নিট পাঠায়;
 *    তাই কাগজে রসিদের মোট − ফেরত − ফি = ব্যাংকে আসা নিট, আর clearing খাত শূন্যে মেলে (CO-র সিদ্ধান্ত ক, 17 Dec 2026)।
 *    ⓘ ফেরতের সারি কাগজের লাইনেই, `kind` = refund; পুরনো সব সারি receipt, পুরনো কাগজের ফেরত 0।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sal_card_settlements', 'refunds')) {
            Schema::table('sal_card_settlements', function (Blueprint $table): void {
                $table->decimal('refunds', 18, 4)->default(0)->after('gross');
            });
        }

        if (! Schema::hasColumn('sal_card_settlement_lines', 'kind')) {
            Schema::table('sal_card_settlement_lines', function (Blueprint $table): void {
                $table->string('kind', 8)->default('receipt')->after('receipt_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('sal_card_settlement_lines', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });

        Schema::table('sal_card_settlements', function (Blueprint $table): void {
            $table->dropColumn('refunds');
        });
    }
};
