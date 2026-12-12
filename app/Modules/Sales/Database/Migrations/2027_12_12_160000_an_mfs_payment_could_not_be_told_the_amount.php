<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিকাশ/নগদ/রকেটের অনলাইন চেকআউট — অঙ্কটা সার্ভার ঠিক করে, ফল আসে সই-করা বার্তায় (সমন্বয়কারী, ১২ ডিসেম্বর ২০২৬;
 *   মালিকের "সবভাবেই যাতে করা যায়" — কার্ড মেশিনের একই ছাঁচ, [[CardChargeService]])।
 *
 * ⓘ `sal_mfs_gateways` — কোন MFS হিসাবে (পদ্ধতি) টাকা যায়, কোন পথে জোড়া (driver), আর ফেরত-খবরের গোপন চাবি (এনক্রিপ্ট)।
 * ⓘ `sal_mfs_payments` — প্রতিটা চেকআউট: সার্ভারের অঙ্ক, বিল নম্বর, অবস্থা, প্রদানকারীর TrxID, দাতার নম্বরের শেষ ৩ অঙ্ক
 *   (বাকিটা ঢাকা), কোন রসিদে খরচ হলো।
 *   ⛔ একটা TrxID একটাই রসিদে — (কোম্পানি, পথ, TrxID) একবার, আর (কোম্পানি, রসিদ) একবার।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sal_mfs_gateways', function (Blueprint $table): void {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 60);
            $table->foreignId('payment_method_id')->constrained('mdm_payment_methods')->restrictOnDelete();
            $table->string('driver', 20);
            $table->string('merchant_ref', 40)->nullable();
            $table->text('secret')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('sal_mfs_payments', function (Blueprint $table): void {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('mfs_gateway_id')->constrained('sal_mfs_gateways')->restrictOnDelete();
            $table->string('bill_no', 40);
            $table->decimal('amount', 18, 4);
            $table->string('status', 12)->default('pending');
            $table->text('checkout')->nullable();
            $table->string('provider_trx_id', 30)->nullable();
            $table->string('payer_msisdn', 16)->nullable();
            $table->boolean('by_hand')->default(false);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'mfs_gateway_id', 'status']);
            $table->unique(['company_id', 'mfs_gateway_id', 'provider_trx_id']);
            $table->unique(['company_id', 'voucher_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_mfs_payments');
        Schema::dropIfExists('sal_mfs_gateways');
    }
};
