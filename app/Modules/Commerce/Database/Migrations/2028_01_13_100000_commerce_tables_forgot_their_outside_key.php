<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⛔ কমার্সের যে টেবিলগুলো বাইরের কী (public_id) ছাড়া তৈরি হয়েছিল (D2–গ্যাপ ৫) — [[PublicIdTest]]: ব্যবসার প্রতিটা টেবিলে থাকে।
 * ⓘ ঘরটা nullable আর unique (ম্যাক্রো `publicId()`); নতুন সারি [[HasPublicId]] নিজে ভরে, পুরনো সারি খালি থাকে —
 *    2026_09_18-এর একই ধাঁচ। শাখার দোকান-ঘর, দোকানের পণ্য আর গুদামের তিনটা টেবিল fe/platform-a-তে abos-64 সারাচ্ছেন, এখানে নয়।
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = [
        'commerce_gateways',
        'commerce_couriers',
        'commerce_delivery_zones',
        'commerce_shipment_events',
        'commerce_buyer_codes',
        'commerce_buyer_addresses',
        'commerce_order_gift_cards',
        'commerce_subscriptions',
        'commerce_subscription_lines',
        'commerce_flash_sales',
        'commerce_flash_sale_lines',
        'commerce_flash_sale_uses',
        'commerce_referral_codes',
        'commerce_referrals',
        'commerce_carts',
        'commerce_wishlist_items',
        'commerce_reviews',
        'commerce_social_channels',
        'commerce_marketplace_links',
        'commerce_marketplace_orders',
        'commerce_visits',
        'commerce_hubs',
        'commerce_riders',
        'commerce_rider_runs',
        'commerce_flows',
        'commerce_flow_runs',
        'commerce_experiments',
        'commerce_experiment_hits',
        'commerce_page_redirects',
        'commerce_quote_requests',
        'commerce_bundles',
        'commerce_bundle_items',
        'commerce_saved_carts',
        'commerce_wishlist_shares',
        'commerce_questions',
        'commerce_content_pages',
        'commerce_trade_members',
        'commerce_trade_requests',
        'commerce_refunds',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'public_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $t) {
                $t->publicId();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'public_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropUnique(['public_id']);
                    $t->dropColumn('public_id');
                });
            }
        }
    }
};
