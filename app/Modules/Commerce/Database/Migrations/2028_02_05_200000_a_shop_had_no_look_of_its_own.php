<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৭৪ — দোকানের নিজের চেহারা: মূল রং (#RRGGBB), লোগো আর ব্যানারের ছবি ([[ShopTheme]])। ⛔ ->after() নয়।
 * ⓘ ছবি থাকে Attachment-এ (module commerce, entity shop_logo / shop_banner); এখানে কেবল কোনটা চলছে।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_storefronts', function (Blueprint $table) {
            if (! Schema::hasColumn('commerce_storefronts', 'theme_accent')) {
                $table->string('theme_accent', 7)->nullable();
            }
            if (! Schema::hasColumn('commerce_storefronts', 'theme_logo_id')) {
                $table->unsignedBigInteger('theme_logo_id')->nullable();
            }
            if (! Schema::hasColumn('commerce_storefronts', 'theme_banner_id')) {
                $table->unsignedBigInteger('theme_banner_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['theme_accent', 'theme_logo_id', 'theme_banner_id'] as $column) {
            if (Schema::hasColumn('commerce_storefronts', $column)) {
                Schema::table('commerce_storefronts', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
