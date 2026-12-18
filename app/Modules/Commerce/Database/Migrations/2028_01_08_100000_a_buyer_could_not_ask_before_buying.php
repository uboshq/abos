<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ E8 (8 Jan 2028) — ক্রেতা কেনার আগে পণ্য নিয়ে প্রশ্ন করতে পারতেন না; এখন লগইন করা ক্রেতা প্রশ্ন করেন, কর্মী উত্তর দিলে পণ্যের পাতায় দেখায় ([[Questions]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_questions')) {
            Schema::create('commerce_questions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmq_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmq_sf_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'cmq_pr_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmq_cu_fk')->cascadeOnDelete();
                $table->text('body');
                /* ⓘ pending, answered, hidden — দোকানে কেবল answered */
                $table->string('status', 10)->default('pending');
                $table->text('answer')->nullable();
                $table->foreignId('answered_by')->nullable()->constrained('users', 'id', 'cmq_us_fk')->nullOnDelete();
                $table->timestamp('answered_at')->nullable();
                $table->timestamps();

                $table->index(['storefront_id', 'product_id', 'status'], 'cmq_show_ix');
                $table->index(['storefront_id', 'customer_id', 'status'], 'cmq_mine_ix');
                $table->index(['company_id', 'status'], 'cmq_queue_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_questions');
    }
};
