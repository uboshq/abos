<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An ordinary sales bill paid online (owner, 2 Jan 2027): a link for the bill, and every try at a gateway.
 *
 * The link keeps no amount: the customer pays what the bill owes at that moment. Only the sha256 of its token is kept.
 * (gateway, gateway_ref) is unique, so one gateway transaction is booked once. The gateway accounts stay in Commerce.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sal_pay_links')) {
            Schema::create('sal_pay_links', function (Blueprint $t): void {
                $t->id();
                $t->uuid('public_id')->unique();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $t->foreignId('sales_invoice_id')->constrained('sal_invoices')->cascadeOnDelete();
                $t->char('token_hash', 64)->unique();
                $t->timestamp('expires_at');
                $t->timestamp('cancelled_at')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('sal_web_payments')) {
            Schema::create('sal_web_payments', function (Blueprint $t): void {
                $t->id();
                $t->uuid('public_id')->unique();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('pay_link_id')->constrained('sal_pay_links')->cascadeOnDelete();
                $t->unsignedBigInteger('gateway_id');
                $t->string('gateway', 20);
                $t->decimal('amount', 18, 4);
                $t->string('currency', 3)->default('BDT');
                $t->string('status', 12)->default('started');
                $t->string('tran_id', 30)->unique();
                $t->string('session_ref', 191)->nullable();
                $t->string('gateway_ref', 191)->nullable();
                $t->json('raw')->nullable();
                $t->string('failed_reason', 255)->nullable();
                $t->unsignedBigInteger('receipt_voucher_id')->nullable();
                $t->timestamp('paid_at')->nullable();
                $t->unsignedTinyInteger('rechecks')->default(0);
                $t->timestamp('rechecked_at')->nullable();
                $t->timestamps();
                $t->unique(['gateway', 'gateway_ref'], 'salwp_gateway_ref_uq');
                $t->index(['status', 'rechecks'], 'salwp_status_rechecks_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_web_payments');
        Schema::dropIfExists('sal_pay_links');
    }
};
