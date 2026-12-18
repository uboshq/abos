<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ E3 (1 Jan 2028) — কিট/বান্ডল: কয়েকটা পণ্য একসাথে এক ক্লিকে ([[Bundles]])।
 * ⓘ কিট নিজে কোনো পণ্য নয়, মজুদ রাখে না — কেনার সময় উপাদানের লাইন হয়ে অর্ডারে বসে (দাম, মজুদ, বিল আগের পথে)।
 * ⛔ কিটের নিজের ছাড় নেই — ছাড় কেবল প্রোমোশনের সই-করা অফারে (মালিকের নিয়ম)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_bundles')) {
            Schema::create('commerce_bundles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmbun_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmbun_sf_fk')->cascadeOnDelete();
                $table->string('name_en', 120);
                $table->string('name_bn', 120)->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmbun_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['storefront_id', 'is_active'], 'cmbun_shop_ix');
            });
        }

        if (! Schema::hasTable('commerce_bundle_items')) {
            Schema::create('commerce_bundle_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('bundle_id')->constrained('commerce_bundles', 'id', 'cmbuni_bu_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'cmbuni_pr_fk')->restrictOnDelete();
                $table->decimal('qty', 18, 4);

                $table->unique(['bundle_id', 'product_id'], 'cmbuni_one_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_bundle_items');
        Schema::dropIfExists('commerce_bundles');
    }
};
