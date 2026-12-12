<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ফোনটা নষ্ট হয়ে ফিরল, আর কেসটা কেউ লিখে রাখেনি (কোঅর্ডিনেটর, POS warranty/RMA, ১২ ডিসেম্বর ২০২৬)।
 *
 * ── ⛔ ছিল ──────────────────────────────────────────────────────────────
 * গ্রাহক ওয়ারেন্টিতে ফোন আনলে ফোনটা কোথায় — দোকানে, কোম্পানির সার্ভিসে, নাকি ফেরত দেওয়া হয়েছে — কোথাও লেখা থাকত না।
 * পিস "বিক্রীত" থেকে যেত, আর বদলে দেওয়া নতুন ফোনের খাতায় কোনো গ্রাহক থাকত না।
 *
 * ── ⭐ এখন ─────────────────────────────────────────────────────────────
 * - `inv_rma_cases`: একটা দাবি = একটা পিস। নম্বর RMA-…, ধাপ received → sent_out → back → returned / replaced।
 *   "ওয়ারেন্টির মধ্যে কি না" খোলার দিনে পিসের `warranty_to` দেখে নিজে বসে, আর তারিখটা কেসেই লেখা থাকে —
 *   পরে পিসের তারিখ বদলালেও দাবির দিনের সত্যি বদলায় না।
 * - `inv_products.warranty_days`: নতুন মালের ওয়ারেন্টি, দিনে। কাউন্টারে মাস না লিখলে বিক্রির দিন থেকে এটাই।
 *
 * ⓘ টাকা বা খাতার কোনো ঘর নেই — দাবি টাকা নাড়ে না; বদলে দিলে কেবল মজুদের চলাচল ([[RmaService::replace()]])।
 * ⓘ গ্রাহকের নাম লেখা থাকে, সম্পর্ক নয় — পিসের `sold_to`-র একই কারণে (Inventory Customer-এর উপর দাঁড়ায় না)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_products', function (Blueprint $t) {
            $t->unsignedSmallInteger('warranty_days')->nullable()->after('track_serial');
        });

        Schema::create('inv_rma_cases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('case_no', 40);
            $t->foreignId('serial_number_id')->constrained('inv_serial_numbers')->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('inv_products')->cascadeOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained('inv_warehouses')->nullOnDelete();

            $t->string('customer_name', 200)->nullable();
            $t->string('customer_phone', 30)->nullable();
            $t->string('sale_source_type', 60)->nullable();
            $t->unsignedBigInteger('sale_source_id')->nullable();
            $t->date('sold_on')->nullable();

            $t->text('problem');
            $t->date('received_on');
            $t->date('warranty_to')->nullable();
            $t->boolean('within_warranty')->default(false);

            $t->string('status', 30);
            $t->string('sent_to_kind', 20)->nullable();
            $t->string('sent_to_name', 200)->nullable();
            $t->date('sent_on')->nullable();
            $t->date('back_on')->nullable();
            $t->text('back_note')->nullable();
            $t->date('closed_on')->nullable();
            $t->foreignId('replacement_serial_id')->nullable()->constrained('inv_serial_numbers')->nullOnDelete();

            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->char('public_id', 36)->nullable();
            $t->timestamps();

            $t->unique(['company_id', 'case_no'], 'inv_rma_case_no');
            $t->index(['company_id', 'status'], 'inv_rma_state');
            $t->index('serial_number_id', 'inv_rma_piece');
            $t->unique('public_id', 'inv_rma_public');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_rma_cases');

        Schema::table('inv_products', function (Blueprint $t) {
            $t->dropColumn('warranty_days');
        });
    }
};
