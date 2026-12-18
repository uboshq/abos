<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D6 কনসেন্ট (30 Dec 2026) — দোকান চাইলে ক্রেতাকে আগে জিজ্ঞেস করে: বিজ্ঞাপনের মাপ (Meta/TikTok) চলবে কি না।
 * ⓘ চালু থাকলে "হ্যাঁ" না বলা পর্যন্ত ক্লিকের চিহ্ন রাখা হয় না, অর্ডারের খবরও যায় না ([[SocialEvents]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'ads_consent')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('ads_consent')->default(false)->after('show_currencies');
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_storefronts', function (Blueprint $table) {
            $table->dropColumn('ads_consent');
        });
    }
};
