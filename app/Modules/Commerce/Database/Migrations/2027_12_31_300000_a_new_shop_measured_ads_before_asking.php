<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ abos-64-র পড়া (31 Dec 2026) — আন্তর্জাতিক নিয়ম: জিজ্ঞেস না করে বিজ্ঞাপনের মাপ নয় (GDPR/ePrivacy)।
 *    `ads_consent` এখন ডিফল্ট true — নতুন দোকান আগে জিজ্ঞেস করে; দোকান চাইলে বন্ধ করতে পারে।
 * ⓘ আগের সারিগুলো (30 Dec-এর পরে বানানো, তখনকার ডিফল্ট false) এখানে বদলানো হয় না — দোকানের নিজের সেটিং ([[Storefront::$attributes]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'ads_consent')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('ads_consent')->default(true)->change();
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_storefronts', function (Blueprint $table) {
            $table->boolean('ads_consent')->default(false)->change();
        });
    }
};
