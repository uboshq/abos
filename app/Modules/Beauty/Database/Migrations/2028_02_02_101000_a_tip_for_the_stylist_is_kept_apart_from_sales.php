<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — টিপ (B0 নকশা ১.২ `bw_tips`; নমুনা ট্যাব ৫ "টিপ · তানিয়া (দোকানের আয় নয়)")।
 *
 * ⓘ টাকা আসে বিলের সঙ্গেই, কিন্তু বিক্রির লাইন নয়: আদায়ের ভাউচার, ডেবিট টাকার খাত / ক্রেডিট ২১৫৮ কর্মীর প্রাপ্য টিপ।
 *   বেতনের সঙ্গে দেওয়ার কাজ HR-এর পথে (কমিশন ও টিপ — Service Mgt-এর ভাগ), তাই `paid_ref` খালি থাকে।
 * ⓘ কর্মীর সারি (`bw_professionals`) B1-এর টেবিল, একই রিলিজে আসছে, তাই এখানে কেবল নম্বর + নাম।
 * ⛔ FK-র নাম `bwt_` দিয়ে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bw_tips')) {
            return;
        }

        Schema::create('bw_tips', function (Blueprint $t): void {
            $t->id();
            $t->publicId();
            $t->foreignId('company_id')->constrained('companies', 'id', 'bwt_company_fk')->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'bwt_branch_fk')->cascadeOnDelete();
            $t->unsignedBigInteger('appointment_id')->nullable();
            $t->foreignId('queue_ticket_id')->nullable()->constrained('bw_queue_tickets', 'id', 'bwt_queue_ticket_fk')->nullOnDelete();
            $t->unsignedBigInteger('professional_id')->nullable();
            $t->string('professional_name', 80);
            $t->decimal('amount', 18, 4);
            $t->foreignId('sales_invoice_id')->nullable()->constrained('sal_invoices', 'id', 'bwt_sales_invoice_fk')->nullOnDelete();
            $t->foreignId('voucher_id')->nullable()->constrained('vouchers', 'id', 'bwt_voucher_fk')->nullOnDelete();
            $t->string('paid_ref', 60)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwt_created_by_fk')->nullOnDelete();
            $t->timestamps();

            $t->index(['company_id', 'professional_id', 'created_at'], 'bwt_professional_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_tips');
    }
};
