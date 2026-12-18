<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ হেডলেস দোকান (Shopify Storefront API-র মতো): অ্যাপ বা অন্য ফ্রন্টএন্ড দোকানের তাক পড়ে — শুধু পড়া, JSON।
 * ⛔ চাবি কোথাও সরাসরি নেই — কেবল sha256 আর শেষ ৪ অক্ষর (চেনার জন্য); নতুন চাবি দিলে পুরনোটা বন্ধ ([[StorefrontApiController]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'api_key_hash')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->string('api_key_hash', 64)->nullable();
                $table->string('api_key_hint', 4)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_storefronts', function (Blueprint $table) {
            $table->dropColumn(['api_key_hash', 'api_key_hint']);
        });
    }
};
