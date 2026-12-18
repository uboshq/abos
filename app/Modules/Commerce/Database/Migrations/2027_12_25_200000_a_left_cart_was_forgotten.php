<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D5জ (25 Dec 2026) — ফেলে যাওয়া কার্ট: চেকআউটে দেওয়া পণ্য আর ফোন; অর্ডার না হলে ক্রেতার সম্মতিতে দিনে একবার মনে করানো ([[CartReminders]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_carts')) {
            Schema::create('commerce_carts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmcart_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmcart_sf_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers', 'id', 'cmcart_cu_fk')->nullOnDelete();
                /* ⓘ যেমন লেখা (SMS যায় এখানে) আর মেলানোর চাবি — শেষ ৯ অঙ্ক ([[DuplicateGuard::normalisePhone()]]) */
                $table->string('phone', 20);
                $table->char('phone_key', 9);
                $table->string('name', 120)->nullable();
                $table->json('lines');
                /* ⓘ ক্রেতার নিজের টিক — "অর্ডার না হলে মনে করিয়ে দিন"; শুরুতে না */
                $table->boolean('consent')->default(false);
                /* ⓘ open, converted, stopped, expired */
                $table->string('status', 10)->default('open');
                $table->unsignedTinyInteger('reminders')->default(0);
                $table->date('last_reminded_on')->nullable();
                $table->char('token', 40);
                $table->timestamps();

                $table->unique('token', 'cmcart_token_uq');
                $table->index(['storefront_id', 'phone_key', 'status'], 'cmcart_open_ix');
                $table->index(['status', 'updated_at'], 'cmcart_due_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_carts');
    }
};
