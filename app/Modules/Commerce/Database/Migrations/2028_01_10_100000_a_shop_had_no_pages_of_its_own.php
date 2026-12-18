<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ দোকানের নিজের পাতা (ছোট CMS; Shopify "Pages" / BigCommerce "Web pages"): ল্যান্ডিং, "আমাদের কথা", ফেরতের নিয়ম —
 * লেখা Markdown-এ (HTML কেটে ফেলা হয়), চাইলে কয়েকটা পণ্য সাজানো; পাদটীকায় লিংক ([[ContentPageController]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_content_pages')) {
            Schema::create('commerce_content_pages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmcp_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmcp_sf_fk')->cascadeOnDelete();
                $table->string('slug', 80);
                $table->string('title_en', 160);
                $table->string('title_bn', 160)->nullable();
                $table->text('body_en')->nullable();
                $table->text('body_bn')->nullable();
                $table->string('seo_description', 300)->nullable();
                /* ⓘ সাজানো পণ্য (product_id-র তালিকা, এই দোকানে প্রকাশিত) */
                $table->json('products')->nullable();
                $table->boolean('is_published')->default(false);
                $table->boolean('in_footer')->default(false);
                $table->unsignedSmallInteger('sort')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmcp_us_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['storefront_id', 'slug'], 'cmcp_slug_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_content_pages');
    }
};
