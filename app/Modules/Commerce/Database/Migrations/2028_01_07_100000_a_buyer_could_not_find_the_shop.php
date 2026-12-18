<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ E10 (7 Jan 2028) — ক্রেতা জানতেন না মাল কোথায় তুলবেন: দোকানের পিকআপের পাতা (শাখার ঠিকানা, ফোন, খোলার সময়, ম্যাপের লিংক) আর
 * একই কোম্পানির অন্য চালু দোকানগুলো ([[StorefrontController::pickups()]])।
 * ⓘ শাখার ঠিকানা আর ফোন শাখার নিজের ঘর থেকে; এখানে কেবল কমার্সের নিজের বাড়তি কথা — শাখার টেবিল বদলায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'pickup_hours')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->string('pickup_hours', 120)->nullable();
                $table->string('pickup_note', 300)->nullable();
                $table->decimal('pickup_lat', 10, 7)->nullable();
                $table->decimal('pickup_lng', 10, 7)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_storefronts', function (Blueprint $table) {
            $table->dropColumn(['pickup_hours', 'pickup_note', 'pickup_lat', 'pickup_lng']);
        });
    }
};
