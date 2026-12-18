<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D6খ (27 Dec 2026) — পণ্যের ফিড (Google Merchant Center; একই ছাঁচ Facebook/Instagram/TikTok ক্যাটালগও নেয়):
 *    দোকানপ্রতি একটা গোপন চাবি — ফিডের ঠিকানায় বসে; কর্মী নতুন চাবি বানালে পুরনো ঠিকানা বন্ধ ([[ProductFeed]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'feed_token')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->char('feed_token', 40)->nullable()->after('referral_min_order');
                $table->unique('feed_token', 'cmsf_feed_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_storefronts', function (Blueprint $table) {
            $table->dropUnique('cmsf_feed_uq');
            $table->dropColumn('feed_token');
        });
    }
};
