<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ আবার কেনার মনে-করানো SMS (অ্যাপোলোর Refill Reminder, মালিক ১৮ ডিসেম্বর ২০২৬; [[CounterFeatures]] `refill`)।
 * ⓘ কাউন্টারে "কত দিন পরে" দিলে একটা অপেক্ষার সারি; দিন এলে [[RefillReminders]] অফিসের ফোন-পথে (SMS আউটবক্স) পাঠায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sal_refill_reminders')) {
            Schema::create('sal_refill_reminders', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies');
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('invoice_id')->unique()->constrained('sal_invoices')->cascadeOnDelete();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->string('name', 120)->nullable();
                $table->string('phone', 20);
                $table->date('due_on')->index();
                $table->string('status', 12)->default('waiting')->index();
                $table->unsignedBigInteger('party_message_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_refill_reminders');
    }
};
