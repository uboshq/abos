<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ কোম্পানির বিল (অ্যাপোলোর Corporate Billing, মালিক ১৮ ডিসেম্বর ২০২৬) — বিলের গ্রাহক কোম্পানি, কিন্তু মাল নিলেন
 *   তাদের একজন (কর্মী/রোগী)। তাঁর নাম, ফোন আর কোম্পানির রেফ এখানে; কোম্পানি কত দেবে (`company_share`) তা বিলের বাকি।
 *
 * ⓘ আলাদা টেবিল — পাকা বিলের সারিতে হাত পড়ে না ([[DocumentFingerprint]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sal_invoice_billed_for')) {
            Schema::create('sal_invoice_billed_for', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies');
                $table->foreignId('invoice_id')->unique()->constrained('sal_invoices')->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('phone', 20)->nullable();
                $table->string('ref', 60)->nullable();
                $table->decimal('company_share', 18, 4)->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_invoice_billed_for');
    }
};
