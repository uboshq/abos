<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D6ক (26 Dec 2026) — রিভিউ ও রেটিং: কেবল হাতে পাওয়া অর্ডারের ক্রেতা, পণ্যপ্রতি একটা; কর্মী দেখে প্রকাশ করেন ([[Reviews]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_reviews')) {
            Schema::create('commerce_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmrev_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmrev_sf_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'cmrev_pr_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmrev_cu_fk')->cascadeOnDelete();
                /* ⓘ যে অর্ডারে কেনা — "যাচাই করা ক্রেতা"-র প্রমাণ */
                $table->foreignId('online_order_id')->nullable()->constrained('commerce_orders', 'id', 'cmrev_or_fk')->nullOnDelete();
                $table->unsignedTinyInteger('rating');
                $table->text('body')->nullable();
                /* ⓘ pending, published, hidden */
                $table->string('status', 10)->default('pending');
                $table->text('reply')->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users', 'id', 'cmrev_us_fk')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();

                $table->unique(['storefront_id', 'customer_id', 'product_id'], 'cmrev_one_uq');
                $table->index(['storefront_id', 'product_id', 'status'], 'cmrev_show_ix');
                $table->index(['company_id', 'status'], 'cmrev_queue_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_reviews');
    }
};
