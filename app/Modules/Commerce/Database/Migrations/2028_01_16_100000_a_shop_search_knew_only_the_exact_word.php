<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ১৫ — দোকানের খোঁজে সমার্থক শব্দ (Shopify "Search & Discovery"-র synonyms-এর মতো):
 * এক সারি = এক দল শব্দ যেগুলো একই জিনিস বোঝায় (যেমন "mobile, phone, ফোন")। একটা লিখে খুঁজলে বাকিগুলোও মেলে ([[SearchWords]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_search_words')) {
            Schema::create('commerce_search_words', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmsw_co2_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmsw_sf2_fk')->cascadeOnDelete();
                /* ⓘ ছোট হাতের, কমা দিয়ে আলাদা, ২ থেকে ১০টা শব্দ */
                $table->string('words', 500);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmsw_us_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['storefront_id', 'is_active'], 'cmsw_sf_ac_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_search_words');
    }
};
