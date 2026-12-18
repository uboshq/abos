<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D5চ (24 Dec 2026) — ফ্ল্যাশ সেল: ঘণ্টা-মিনিটে বাঁধা সময়ে পণ্যের কম দাম, মোট কতটা আর ক্রেতাপিছু কতটা।
 * ⓘ ছাড় তাই সইয়ের পরেই চালু ([[FlashSales::submit()]]); বিক্রি হওয়া একক অর্ডারে বাঁধা, বাতিলে ফেরে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_flash_sales')) {
            Schema::create('commerce_flash_sales', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmfs_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmfs_sf_fk')->cascadeOnDelete();
                $table->string('name', 120);
                $table->dateTime('starts_at');
                $table->dateTime('ends_at');
                /* ⓘ draft, pending (সইয়ের অপেক্ষা), approved, rejected, stopped */
                $table->string('status', 10)->default('draft');
                $table->unsignedBigInteger('approval_id')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmfs_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['storefront_id', 'status', 'starts_at'], 'cmfs_live_ix');
            });
        }

        if (! Schema::hasTable('commerce_flash_sale_lines')) {
            Schema::create('commerce_flash_sale_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('flash_sale_id')->constrained('commerce_flash_sales', 'id', 'cmfsl_fs_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'cmfsl_pr_fk')->restrictOnDelete();
                $table->decimal('price', 18, 4);
                /* ⓘ null = মজুদ যতটা; নইলে এই সেলে সর্বোচ্চ এতটা */
                $table->decimal('units_cap', 18, 4)->nullable();
                $table->decimal('per_buyer', 18, 4)->nullable();
                $table->decimal('units_sold', 18, 4)->default(0);
                $table->timestamps();

                $table->unique(['flash_sale_id', 'product_id'], 'cmfsl_one_uq');
            });
        }

        if (! Schema::hasTable('commerce_flash_sale_uses')) {
            Schema::create('commerce_flash_sale_uses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('flash_sale_line_id')->constrained('commerce_flash_sale_lines', 'id', 'cmfsu_ln_fk')->cascadeOnDelete();
                $table->foreignId('online_order_id')->constrained('commerce_orders', 'id', 'cmfsu_or_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmfsu_cu_fk')->restrictOnDelete();
                $table->decimal('qty', 18, 4);
                $table->timestamp('released_at')->nullable();
                $table->timestamps();

                $table->index(['flash_sale_line_id', 'customer_id'], 'cmfsu_buyer_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_flash_sale_uses');
        Schema::dropIfExists('commerce_flash_sale_lines');
        Schema::dropIfExists('commerce_flash_sales');
    }
};
