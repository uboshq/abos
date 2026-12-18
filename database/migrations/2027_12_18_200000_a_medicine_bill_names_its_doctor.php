<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ওষুধের বিলে ডাক্তার আর রোগী (অ্যাপোলোর হলুদ ঘর, মালিক ১৮ ডিসেম্বর ২০২৬; [[CounterFeatures]] `doctor`)।
 * ⓘ প্রেসক্রিপশনের ছবি বিলেরই সংযুক্তি (`sales_invoice`); আলাদা টেবিল — পাকা বিলের সারিতে হাত পড়ে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sal_invoice_rx')) {
            Schema::create('sal_invoice_rx', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies');
                $table->foreignId('invoice_id')->unique()->constrained('sal_invoices')->cascadeOnDelete();
                $table->string('doctor', 120)->nullable();
                $table->string('patient', 120)->nullable();
                $table->boolean('has_photo')->default(false);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_invoice_rx');
    }
};
