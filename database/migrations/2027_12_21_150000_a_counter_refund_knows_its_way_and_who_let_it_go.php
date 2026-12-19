<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ টাকা ফেরতের পথ (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬) — প্রতিটা ফেরত এক সারি: কোন বিলের বা কোন গ্রাহকের জমার, কোন পথে কত
 *   (`parts`), কে চাইলেন, কে ছাড়লেন আর কীভাবে (`approval`: self_approved · within_limit · owner_pin · request)।
 * ⓘ অনুমোদনের অপেক্ষায় থাকলে `status` waiting — টাকা যায় অনুমোদনের পরে ([[CounterRefunds]])। দিন বন্ধের পাতা এখান থেকেই পড়ে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sal_counter_refunds')) {
            return;
        }

        Schema::create('sal_counter_refunds', function (Blueprint $table): void {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies', indexName: 'scrf_company_fk');
            $table->unsignedBigInteger('branch_id')->nullable()->index('scrf_branch_idx');
            $table->foreignId('customer_id')->constrained('customers', indexName: 'scrf_customer_fk');
            $table->foreignId('sales_invoice_id')->nullable()->constrained('sal_invoices', indexName: 'scrf_invoice_fk');
            $table->foreignId('sales_return_id')->nullable()->constrained('sal_returns', indexName: 'scrf_return_fk');
            $table->string('kind', 16);
            $table->decimal('amount', 18, 4);
            $table->json('parts')->nullable();
            $table->string('reason', 255)->nullable();
            $table->string('status', 12)->index('scrf_status_idx');
            $table->string('approval', 16)->nullable();
            $table->foreignId('asked_by')->constrained('users', indexName: 'scrf_asked_by_fk');
            $table->foreignId('approved_by')->nullable()->constrained('users', indexName: 'scrf_approved_by_fk');
            $table->timestamp('decided_at')->nullable();
            $table->json('voucher_ids')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'created_at'], 'scrf_company_day_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_counter_refunds');
    }
};
