<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ডিজিটাল কমার্স D3 (19 Dec 2026): অনলাইনে টাকা — SSLCommerz, bKash, Nagad।
 *
 * `commerce_gateways` — কোম্পানির গেটওয়ের হিসাব। ⛔ চাবি আর গোপন কথা কেবল `credentials`-এ, encrypted cast-এ;
 *   কোডে, .env-এ বা commit-এ কখনো নয়। প্রতিটা গেটওয়ে একটা টাকা নেওয়ার পদ্ধতির সাথে বাঁধা (`payment_method_id`) —
 *   টাকা ঐ পদ্ধতির clearing খাতে বসে, settlement মিলিয়ে সইয়ে তবেই ব্যাংকে ([[CardClearing]], [[CardSettlements]])।
 * `commerce_payments` — প্রতিটা টাকা নেওয়ার চেষ্টা; হিসাব বন্ধ থাকলে এটাই কমার্সের আদায়ের খাতা।
 *   ⛔ `tran_id` আমাদের, অনন্য; `gateway_ref` গেটওয়ের (val_id/trxID) — (gateway, gateway_ref) অনন্য: একই লেনদেন দুবার বসে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_gateways')) {
            Schema::create('commerce_gateways', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmgw_co_fk')->cascadeOnDelete();
                /* ⓘ sslcommerz, bkash, nagad */
                $table->string('gateway', 16);
                $table->foreignId('payment_method_id')->constrained('mdm_payment_methods', 'id', 'cmgw_pm_fk')->restrictOnDelete();
                $table->text('credentials');
                $table->boolean('sandbox')->default(true);
                $table->boolean('emi')->default(false);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmgw_cby_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'gateway'], 'cmgw_one_uq');
            });
        }

        if (! Schema::hasTable('commerce_payments')) {
            Schema::create('commerce_payments', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmpy_co_fk')->cascadeOnDelete();
                $table->foreignId('online_order_id')->constrained('commerce_orders', 'id', 'cmpy_or_fk')->restrictOnDelete();
                $table->foreignId('gateway_id')->constrained('commerce_gateways', 'id', 'cmpy_gw_fk')->restrictOnDelete();
                $table->string('gateway', 16);
                $table->decimal('amount', 18, 4);
                $table->char('currency', 3)->default('BDT');
                /* ⓘ started, paid, failed, cancelled, refunded — [[PaymentStatus]] */
                $table->string('status', 12)->default('started');
                $table->string('tran_id', 40);
                /* ⓘ গেটওয়ের নিজের সেশন (bKash paymentID, Nagad paymentReferenceId) — ফেরার সময় মেলানোর জন্য */
                $table->string('session_ref', 100)->nullable();
                /* ⓘ গেটওয়ের লেনদেন নম্বর (SSLCommerz val_id/bank_tran_id, bKash trxID, Nagad issuerPaymentRefNo) */
                $table->string('gateway_ref', 100)->nullable();
                $table->foreignId('receipt_voucher_id')->nullable()->constrained('vouchers', 'id', 'cmpy_vo_fk')->nullOnDelete();
                $table->decimal('refunded_amount', 18, 4)->default(0);
                $table->string('refund_ref', 100)->nullable();
                $table->string('failed_reason', 255)->nullable();
                /* ⓘ গেটওয়ের উত্তর — চাবি, টোকেন, কার্ড নম্বর বাদ দিয়ে ([[OnlinePayments::clean()]]) */
                $table->json('raw')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamp('refunded_at')->nullable();
                $table->timestamps();

                $table->unique('tran_id', 'cmpy_tran_uq');
                $table->unique(['gateway', 'gateway_ref'], 'cmpy_ref_uq');
                $table->index(['company_id', 'status'], 'cmpy_status_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_payments');
        Schema::dropIfExists('commerce_gateways');
    }
};
