<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Beauty digital D3 (19 Dec 2026): online deposits and pay links for appointments.
 *
 * bw_pay_links   - one ask for money (a web deposit after the phone code, or a link staff send for a deposit or the balance);
 *                  the URL carries a random token, only its sha256 is kept.
 * bw_web_payments - every try at a gateway for a link; (gateway, gateway_ref) unique, so one gateway transaction is booked once.
 * The gateway accounts and keys stay in Commerce (commerce_gateways, encrypted) - only the id is kept here, no foreign key
 * across modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_pay_links')) {
            Schema::create('bw_pay_links', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $t->foreignId('appointment_id')->constrained('bw_appointments')->cascadeOnDelete();
                $t->unsignedBigInteger('customer_id')->nullable()->index();
                $t->string('purpose', 16);
                $t->decimal('amount', 18, 4);
                $t->string('currency', 3)->default('BDT');
                $t->char('token_hash', 64)->unique();
                $t->timestamp('expires_at')->nullable();
                $t->timestamp('paid_at')->nullable();
                $t->timestamp('cancelled_at')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['appointment_id', 'paid_at']);
            });
        }

        if (! Schema::hasTable('bw_web_payments')) {
            Schema::create('bw_web_payments', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('pay_link_id')->constrained('bw_pay_links')->cascadeOnDelete();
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
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->unique(['gateway', 'gateway_ref'], 'bwwp_gateway_ref_uq');
                $t->index(['pay_link_id', 'status'], 'bwwp_link_status_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_web_payments');
        Schema::dropIfExists('bw_pay_links');
    }
};
