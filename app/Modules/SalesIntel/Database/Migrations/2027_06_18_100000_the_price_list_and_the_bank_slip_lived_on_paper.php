<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ নমুনা v4-এর পর্দা ১৪ আর ১৬ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।
 *
 * - `si_product_prices` — পণ্যের তিন দর, কবে থেকে: কোম্পানির দর (কোম্পানির নিজের দর), ডিস্ট্রিবিউটর দর (DP — প্রাইমারি এই দরে),
 *                         দোকানের দর (TP — সেকেন্ডারি/ডেলিভারি/ফেরত এই দরে; [[ProductRates]])। ⓘ দর বদলালে নতুন সারি — আগের সারি থাকে, তাই "কবে কোন দর" সবসময় পড়া যায়; এন্ট্রি দর নিজের
 *                         সারিতে লিখে রাখে, তাই দর বদলালে আগের এন্ট্রি বদলায় না। ⛔ একই পণ্যে একই দিনে দুই দর নয়।
 *                         ⓘ কার্টনে কত — ইনভেন্টরির প্যাকেই (`inv_product_units`), এখানে দ্বিতীয় কপি নয়।
 * - `si_bank_lines`     — ব্যাংকের বিবরণীর সারি (CSV/Excel থেকে)। SR-এর আদায়ের দাবির সাথে জোড়া হয়; Finance পাকা করলে তবেই
 *                         আদায় "জমা হয়েছে" ([[BankMatching]])। ⛔ একটা সারি একটাই দাবির সাথে; একই ফাইল দুবার আনলে একই সারি দুবার নয়
 *                         (`fingerprint`)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('si_product_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->foreignId('product_id')->constrained('inv_products')->restrictOnDelete();
            $table->decimal('company_rate', 18, 4)->nullable();
            $table->decimal('distributor_rate', 18, 4)->nullable();
            $table->decimal('outlet_rate', 18, 4)->nullable();
            $table->date('effective_from');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'product_id', 'effective_from'], 'si_price_one_per_day');
        });

        Schema::create('si_bank_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->string('bank_name', 120);
            $table->date('txn_date');
            $table->string('description', 255);
            $table->decimal('amount', 18, 4);
            // ⓘ open = জোড়া হয়নি · matched = দাবির সাথে পাকা · not_ours = এই মডিউলের টাকা নয়
            $table->string('status', 10)->default('open');
            $table->foreignId('entry_id')->nullable()->unique()->constrained('si_entries')->restrictOnDelete();
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('matched_at')->nullable();
            $table->char('fingerprint', 64);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'fingerprint']);
            $table->index(['company_id', 'bank_name', 'txn_date']);
            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('si_bank_lines');
        Schema::dropIfExists('si_product_prices');
    }
};
