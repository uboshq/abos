<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ২৫ — দোকানের নিজের robots.txt (খালি = নিরাপদ ডিফল্ট, [[ShopRobots]]);
 * ⭐ গ্যাপ ২৭ — পণ্যের পাতার ভিডিও-লিংক (কেবল YouTube/Vimeo, [[ProductVideo]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'robots_txt')) {
            Schema::table('commerce_storefronts', function (Blueprint $t) {
                $t->text('robots_txt')->nullable();
            });
        }
        if (! Schema::hasColumn('commerce_product_pages', 'video_url')) {
            Schema::table('commerce_product_pages', function (Blueprint $t) {
                $t->string('video_url', 300)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefronts', 'robots_txt')) {
            Schema::table('commerce_storefronts', fn (Blueprint $t) => $t->dropColumn('robots_txt'));
        }
        if (Schema::hasColumn('commerce_product_pages', 'video_url')) {
            Schema::table('commerce_product_pages', fn (Blueprint $t) => $t->dropColumn('video_url'));
        }
    }
};
