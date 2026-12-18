<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ EFD/SDC (NBR) — শাখা/কাউন্টারের যন্ত্র আর প্রতিটা বিল যন্ত্রে পাঠানোর লগ (মালিক, ১৭ ডিসেম্বর ২০২৬; [[EfdLink]])।
 * ⓘ আসল NBR API এখনো নেই — যন্ত্রের `driver` = manual: বিল "অপেক্ষায়" থাকে, যন্ত্রের ছাপা নম্বর হাতে বসে।
 *   `cash_till_id` ফাঁকা = গোটা শাখার যন্ত্র; ভরা = ওই কাউন্টারের।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pos_efd_devices')) {
            Schema::create('pos_efd_devices', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('cash_till_id')->nullable()->constrained('cash_tills')->nullOnDelete();
                $table->string('device_no', 40);
                $table->string('name', 80)->nullable();
                $table->string('driver', 20)->default('manual');
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'device_no'], 'pos_efd_devices_no_unique');
                $table->index(['company_id', 'branch_id', 'is_active'], 'pos_efd_devices_branch_idx');
            });
        }

        if (! Schema::hasTable('pos_efd_sends')) {
            Schema::create('pos_efd_sends', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('device_id')->constrained('pos_efd_devices')->restrictOnDelete();
                $table->foreignId('sales_invoice_id')->constrained('sal_invoices')->cascadeOnDelete();
                $table->string('status', 10)->default('pending');
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->string('efd_no', 60)->nullable();
                $table->string('qr_payload', 500)->nullable();
                $table->string('error', 300)->nullable();
                $table->timestamp('last_tried_at')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'sales_invoice_id'], 'pos_efd_sends_invoice_unique');
                $table->index(['company_id', 'status'], 'pos_efd_sends_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_efd_sends');
        Schema::dropIfExists('pos_efd_devices');
    }
};
