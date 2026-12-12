<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বাংলা QR ধাপ গ — ব্যাংকের "টাকা এল" খবরেই বিল মেটে (সমন্বয়কারী, ১২ ডিসেম্বর ২০২৬; মালিকের "সবভাবেই যাতে করা যায়")।
 *
 * ⓘ `sal_qr_notice_sources` — কোন পদ্ধতির (ব্যাংক/MFS-এর বাংলা QR) খবর কোন পথে আসে (driver) আর তার গোপন চাবি (এনক্রিপ্ট)।
 *   ⓘ Sales-এর নিজের টেবিল — MasterData-র পদ্ধতিতে Sales-এর ঘর বসে না।
 * ⓘ `sal_qr_payments` — প্রতিটা বিলের QR: সার্ভারের অঙ্ক, বিল নম্বর, QR-এর লেখা আর তার hash, অবস্থা, ব্যাংকের রেফারেন্স,
 *   দাতার হিসাবের শেষ ৩ অঙ্ক, কোন রসিদে খরচ হলো। মেলে না এমন খবরও এখানে থাকে (`orphan`) — দিনশেষের মেলানোর জন্য।
 *   ⛔ একটা ব্যাংক-রেফারেন্স এক পদ্ধতিতে একবার; একটা QR এক রসিদে একবার।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sal_qr_notice_sources', function (Blueprint $table): void {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('payment_method_id')->constrained('mdm_payment_methods')->restrictOnDelete();
            $table->string('driver', 20);
            $table->text('secret')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'payment_method_id']);
        });

        Schema::create('sal_qr_payments', function (Blueprint $table): void {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('payment_method_id')->constrained('mdm_payment_methods')->restrictOnDelete();
            $table->string('bill_no', 25);
            $table->decimal('amount', 18, 4);
            $table->text('payload')->nullable();
            $table->char('payload_hash', 64)->nullable();
            $table->string('status', 12)->default('pending');
            $table->timestamp('expires_at')->nullable();
            $table->string('bank_ref', 40)->nullable();
            $table->string('payer_account', 16)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'payment_method_id', 'bill_no', 'status'], 'sal_qr_pay_bill');
            $table->unique(['company_id', 'payment_method_id', 'bank_ref'], 'sal_qr_pay_ref');
            $table->unique(['company_id', 'voucher_id'], 'sal_qr_pay_voucher');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_qr_payments');
        Schema::dropIfExists('sal_qr_notice_sources');
    }
};
