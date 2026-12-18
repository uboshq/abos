<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⓘ অনলাইনে নেওয়া টাকার ফেরত — D3-২ (17 Dec 2026)। এক টাকার একাধিক আংশিক ফেরত হতে পারে, তাই আলাদা সারি।
 *    গেটওয়ে নিজে ফেরত দিলে তার নম্বর; না দিলে (যেমন নগদ) বণিক-পোর্টালে ফেরত দিয়ে কর্মী নম্বর লেখেন।
 *    হিসাব চালু থাকলে প্রতিটা ফেরতের একটা পরিশোধ ভাউচার ([[OnlinePayments::refund()]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_refunds')) {
            Schema::create('commerce_refunds', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies');
                $table->foreignId('online_payment_id')->constrained('commerce_payments');
                $table->decimal('amount', 18, 4);
                $table->string('ref', 120);
                $table->boolean('by_gateway')->default(false);
                $table->string('reason', 255);
                $table->foreignId('voucher_id')->nullable()->constrained('vouchers');
                $table->string('books_note', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users');
                $table->timestamps();

                $table->index(['company_id', 'online_payment_id'], 'cmrf_payment_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_refunds');
    }
};
