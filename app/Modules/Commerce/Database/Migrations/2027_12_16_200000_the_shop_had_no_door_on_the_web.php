<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ডিজিটাল কমার্স ধাপ D1 (১৬ ডিসেম্বর ২০২৬): অনলাইন দোকান আর তাতে কোন পণ্য দেখাবে।
 *
 * ⓘ গড়ন NEXUS থেকে নেওয়া (dc_storefronts, dc_storefront_domains, dc_storefront_warehouses, dc_storefront_products),
 * তবে ABOS-এর ধরনে নতুন করে লেখা।
 *
 * ⛔ পণ্য, দাম আর মজুদ এখানে নতুন করে রাখা হয় না:
 * - পণ্য আসে `inv_products` থেকে;
 * - দাম আসে দোকানের দামের তালিকা (`mdm_price_lists`) থেকে;
 * - মজুদ আসে দোকানের গুদামগুলো থেকে, ধরে রাখা মাল বাদ দিয়ে।
 * এখানে থাকে শুধু ওয়েবের জিনিস: কোন দোকানে, কবে থেকে কবে পর্যন্ত, ওয়েবের নাম, লেখা, ছবি।
 */
return new class extends Migration
{
    public function up(): void
    {
        /* একটা অনলাইন দোকান। এক শাখার, এক দামের তালিকার। খসড়া → চালু → বন্ধ। */
        if (! Schema::hasTable('commerce_storefronts')) {
            Schema::create('commerce_storefronts', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmsf_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'cmsf_br_fk')->restrictOnDelete();
                $table->string('code', 20);
                $table->string('name_en', 120);
                $table->string('name_bn', 120)->nullable();
                $table->foreignId('price_list_id')->nullable()->constrained('mdm_price_lists', 'id', 'cmsf_pl_fk')->nullOnDelete();
                /* ⓘ draft, live, closed — [[StorefrontStatus]] */
                $table->string('status', 8)->default('draft');
                $table->string('default_locale', 2)->default('bn');
                $table->string('currency', 3)->default('BDT');
                /* ⓘ মজুদ এর কম হলে "অল্প আছে"; খালি মানে দেখাবে না */
                $table->unsignedInteger('low_stock_below')->nullable();
                /* ⛔ খসড়া দোকান শুধু এই পাসওয়ার্ডে দেখা যায় (হ্যাশ), আর চালু হওয়ার আগে গুগলে আসে না */
                $table->string('preview_password_hash')->nullable();
                $table->boolean('noindex')->default(true);
                $table->boolean('phone_code_required')->default(true);
                $table->boolean('sign_in_google')->default(false);
                $table->boolean('sign_in_microsoft')->default(false);
                /* ⓘ মজুদ শূন্য হলে: true = "শেষ" দেখায়, false = লুকায় */
                $table->boolean('show_sold_out')->default(true);
                $table->timestamp('live_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmsf_cby_fk')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['company_id', 'code'], 'cmsf_code_uq');
                $table->index(['company_id', 'status'], 'cmsf_status_ix');
            });
        }

        /* দোকানের ঠিকানা। একটা প্রধান; একই ঠিকানা দুই দোকানে (কোনো কোম্পানিতেই) বসে না। */
        if (! Schema::hasTable('commerce_storefront_domains')) {
            Schema::create('commerce_storefront_domains', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmsd_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmsd_sf_fk')->cascadeOnDelete();
                $table->string('host', 190);
                $table->boolean('is_primary')->default(false);
                $table->timestamps();

                $table->unique('host', 'cmsd_host_uq');
                $table->index(['company_id', 'storefront_id'], 'cmsd_sf_ix');
            });
        }

        /* কোন গুদামের মাল এই দোকানে বিক্রি হয়। */
        if (! Schema::hasTable('commerce_storefront_warehouses')) {
            Schema::create('commerce_storefront_warehouses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmsw_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmsw_sf_fk')->cascadeOnDelete();
                $table->foreignId('warehouse_id')->constrained('inv_warehouses', 'id', 'cmsw_wh_fk')->restrictOnDelete();
                $table->timestamps();

                $table->unique(['storefront_id', 'warehouse_id'], 'cmsw_uq');
            });
        }

        /* একটা পণ্য একটা দোকানে: চালু কিনা, আর কবে থেকে কবে পর্যন্ত। */
        if (! Schema::hasTable('commerce_storefront_products')) {
            Schema::create('commerce_storefront_products', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmsp_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmsp_sf_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'cmsp_pr_fk')->restrictOnDelete();
                $table->boolean('published')->default(false);
                $table->timestamp('publish_from')->nullable();
                $table->timestamp('publish_to')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmsp_cby_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['storefront_id', 'product_id'], 'cmsp_uq');
                $table->index(['company_id', 'product_id'], 'cmsp_pr_ix');
            });
        }

        /* পণ্যের ওয়েবের লেখা — সব দোকানে এক। মূল তথ্য (নাম, কোড, দাম) পণ্যের নিজের। */
        if (! Schema::hasTable('commerce_product_pages')) {
            Schema::create('commerce_product_pages', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmpp_co_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'cmpp_pr_fk')->cascadeOnDelete();
                $table->string('slug', 200);
                $table->string('title_en', 200)->nullable();
                $table->string('title_bn', 200)->nullable();
                $table->text('description_en')->nullable();
                $table->text('description_bn')->nullable();
                $table->string('seo_title', 120)->nullable();
                $table->string('seo_description', 300)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmpp_cby_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'product_id'], 'cmpp_pr_uq');
                $table->unique(['company_id', 'slug'], 'cmpp_slug_uq');
            });
        }

        /* পণ্যের ছবি, ক্রমসহ। sort 1 = প্রধান ছবি। */
        if (! Schema::hasTable('commerce_product_images')) {
            Schema::create('commerce_product_images', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmpi_co_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'cmpi_pr_fk')->cascadeOnDelete();
                $table->string('path', 255);
                $table->string('alt', 200)->nullable();
                $table->unsignedSmallInteger('sort')->default(1);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmpi_cby_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'product_id', 'sort'], 'cmpi_sort_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_product_images');
        Schema::dropIfExists('commerce_product_pages');
        Schema::dropIfExists('commerce_storefront_products');
        Schema::dropIfExists('commerce_storefront_warehouses');
        Schema::dropIfExists('commerce_storefront_domains');
        Schema::dropIfExists('commerce_storefronts');
    }
};
