<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৬ — যন্ত্র ছাড়া দাম জানতে চাওয়া: দ্রুত এস্টিমেট ([[Estimate]]; RepairDesk estimates)।
 *   ⓘ ছাপা যায়; যন্ত্র এলে এক চাপে জব কার্ডের ফর্ম ভরে ওঠে, আর জমা হলে এস্টিমেট সেই কাজে বাঁধা।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_estimates')) {
            return;
        }
        Schema::create('svc_estimates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->char('public_id', 36)->nullable();
            $t->string('document_no', 30)->nullable();
            $t->string('customer_name', 200);
            $t->string('customer_phone', 30)->nullable();
            $t->string('device_type', 30);
            $t->string('brand', 60)->nullable();
            $t->string('model', 120)->nullable();
            $t->string('problem', 2000)->nullable();
            $t->json('lines');
            $t->decimal('total', 18, 4)->default(0);
            $t->date('valid_until')->nullable();
            $t->foreignId('job_card_id')->nullable()->constrained('svc_job_cards')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->unique('public_id', 'svc_estimate_public');
            $t->index(['company_id', 'created_at'], 'svc_estimate_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_estimates');
    }
};
