<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ কার্ডে কিস্তি (EMI) — ব্যাংকের প্ল্যান (সমন্বয়কারী, ১২ ডিসেম্বর ২০২৬; গ্যাজেট কাউন্টার)।
 *
 * ── ⓘ বাংলাদেশে কীভাবে চলে ────────────────────────────────────────
 * গ্রাহক ক্রেডিট কার্ডে কিস্তিতে কেনেন; কিস্তি ব্যাংক আর গ্রাহকের মধ্যে — আমাদের খাতায় কিস্তি নেই। ব্যাংক দোকানকে পুরো
 *   টাকা দেয়, দোকানের চার্জ (০% EMI-তে সাধারণত ৩–৬%) কেটে। ⭐ একটা সারি = একটা ব্যাংকের কার্ড-পদ্ধতি × একটা মেয়াদ × সেই
 *   মেয়াদের চার্জ; মেয়াদ বদলালে চার্জ বদলায়, তাই (কোম্পানি, পদ্ধতি, মেয়াদ) একবারই।
 * ⓘ নাম নেই: পদ্ধতির নাম + মেয়াদই নাম ("City Bank কার্ড · ১২ মাস") — আলাদা নাম রাখলে একদিন দুইটা কথা বলত।
 * ⓘ ন্যূনতম অঙ্ক ব্যাংকের নিয়ম (যেমন ৫,০০০-এর নিচে EMI নয়) — না থাকলে খালি।
 *
 * ── ⓘ sal_counter_emis ────────────────────────────────────────────
 * কাউন্টারের প্রতিটা EMI-ভাগের দাগ: কোন বিল, কোন প্ল্যান, সেদিনের মেয়াদ ও হার (প্ল্যান পরে বদলালেও বিলের কথা বদলায় না),
 *   অঙ্ক, চার্জ, আর দুইটা ভাউচার (রসিদ পুরো টাকায়, চার্জের খরচ)। মাস শেষে ব্যাংকের বিবরণীর সাথে এটা দিয়েই মেলানো।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mdm_emi_plans', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('payment_method_id')->constrained('mdm_payment_methods')->restrictOnDelete();
            $t->unsignedTinyInteger('months');
            $t->decimal('merchant_rate', 8, 4);
            $t->decimal('min_amount', 18, 4)->nullable();
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->publicId();
            $t->timestamps();

            $t->unique(['company_id', 'payment_method_id', 'months'], 'mdm_emi_once');
        });

        Schema::create('sal_counter_emis', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sales_invoice_id')->constrained('sal_invoices')->restrictOnDelete();
            $t->foreignId('emi_plan_id')->constrained('mdm_emi_plans')->restrictOnDelete();
            $t->foreignId('payment_method_id')->constrained('mdm_payment_methods')->restrictOnDelete();
            $t->unsignedTinyInteger('months');
            $t->decimal('merchant_rate', 8, 4);
            $t->decimal('amount', 18, 4);
            $t->decimal('charge', 18, 4);
            $t->foreignId('receipt_voucher_id')->constrained('vouchers')->restrictOnDelete();
            $t->foreignId('charge_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $t->publicId();
            $t->timestamps();

            $t->index(['company_id', 'sales_invoice_id'], 'sal_emi_bill');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_counter_emis');
        Schema::dropIfExists('mdm_emi_plans');
    }
};
