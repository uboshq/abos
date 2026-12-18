<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ডিজিটাল কমার্স D5ক (21 Dec 2026): অনলাইন ফেরত (RMA) — ক্রেতা চান, দোকান মানে বা ফেরায়, মাল এলে বিক্রয় ফেরত।
 *
 * `commerce_returns` — ফেরতের অনুরোধ; `lines` = [{product_id, qty}]। ⛔ মাল আর খাতা বিক্রয় ফেরতের নিজের পথে
 *   ([[SalesReturnService]], `sales_return_id`) — এখানে কেবল অনুরোধ আর ধাপ। টাকা ফেরত অনলাইন টাকার ফেরতের পথে ([[OnlinePayments::refund()]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_returns')) {
            Schema::create('commerce_returns', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmrt_co_fk')->cascadeOnDelete();
                $table->foreignId('online_order_id')->constrained('commerce_orders', 'id', 'cmrt_or_fk')->restrictOnDelete();
                /* ⓘ requested, approved, received, rejected — [[OnlineReturn]] */
                $table->string('status', 12)->default('requested');
                $table->json('lines');
                $table->string('reason', 500);
                /* ⓘ buyer (পেমেন্ট লিংকের পাতা থেকে) বা staff */
                $table->string('asked_by', 8)->default('buyer');
                $table->string('answer', 500)->nullable();
                $table->foreignId('sales_return_id')->nullable()->constrained('sal_returns', 'id', 'cmrt_sr_fk')->nullOnDelete();
                $table->foreignId('decided_by')->nullable()->constrained('users', 'id', 'cmrt_dby_fk')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->timestamp('received_at')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'status'], 'cmrt_status_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_returns');
    }
};
