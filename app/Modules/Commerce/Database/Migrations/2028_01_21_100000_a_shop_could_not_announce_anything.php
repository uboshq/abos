<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ২৩ — দোকানের ওপরের ঘোষণার পট্টি, সময় ধরে ("আজ রাত বারোটা পর্যন্ত ফ্রি ডেলিভারি", "ঈদের ছুটিতে ডেলিভারি দেরিতে")।
 * ⓘ A/B পরীক্ষার পট্টি ([[Experiment]]) আলাদা — ওটা দুই রূপের তুলনা; এটা দোকানের নিজের ঘোষণা ([[ShopNotices]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_shop_notices')) {
            Schema::create('commerce_shop_notices', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmsn_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmsn_sf_fk')->cascadeOnDelete();
                $table->timestamp('starts_at');
                /* ⓘ খালি = হাতে তোলা পর্যন্ত */
                $table->timestamp('ends_at')->nullable();
                $table->string('text_en', 200);
                $table->string('text_bn', 200)->nullable();
                /* ⓘ কেবল https; পাতায় rel="noopener nofollow" */
                $table->string('link_url', 500)->nullable();
                $table->string('tone', 12)->default('info');
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmsn_us_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['storefront_id', 'is_active'], 'cmsn_sf_ac_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_shop_notices');
    }
};
