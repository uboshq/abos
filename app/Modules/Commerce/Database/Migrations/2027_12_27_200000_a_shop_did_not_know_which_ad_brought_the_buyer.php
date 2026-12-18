<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D6গ (27 Dec 2026) — Facebook/Instagram/TikTok শপ: ক্যাটালগ ফিডে (D6খ); এখানে দুটো বাকি অংশ —
 *    (১) অর্ডার কোথা থেকে এল (utm_source / fbclid / ttclid), (২) অর্ডারের খবর সার্ভার থেকে Meta আর TikTok-কে
 *    (Conversions API / Events API) — বিজ্ঞাপন কোন অর্ডার আনল তা ওরা জানে ([[SocialEvents]])।
 * ⛔ চাবি কেবল encrypted ঘরে; কোনো পাতায়, JSON-এ বা নিরীক্ষার খাতায় নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_social_channels')) {
            Schema::create('commerce_social_channels', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmsoc_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmsoc_sf_fk')->cascadeOnDelete();
                /* ⓘ meta (Facebook + Instagram), tiktok */
                $table->string('kind', 10);
                $table->string('pixel_id', 40);
                $table->text('access_token');
                $table->string('test_code', 40)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_sent_at')->nullable();
                $table->string('last_error', 255)->nullable();
                $table->timestamps();

                $table->unique(['storefront_id', 'kind'], 'cmsoc_one_uq');
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'source')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                /* ⓘ facebook, instagram, tiktok, google, other — null = সরাসরি */
                $table->string('source', 20)->nullable()->after('channel');
                /* ⓘ বিজ্ঞাপনের ক্লিকের চিহ্ন (fbc, ttclid) — কেবল ওই প্ল্যাটফর্মকে ফেরত দেওয়ার জন্য */
                $table->json('click_ids')->nullable()->after('source');
                $table->index(['storefront_id', 'source'], 'cmor_src_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->dropIndex('cmor_src_ix');
            $table->dropColumn(['source', 'click_ids']);
        });
        Schema::dropIfExists('commerce_social_channels');
    }
};
