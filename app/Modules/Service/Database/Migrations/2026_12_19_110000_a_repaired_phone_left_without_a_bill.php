<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ S4 — জব কার্ড থেকে বিল (বিক্রয়ের ধরে রাখা বিল, কাউন্টারে টাকা) আর হাতে তুলে দেওয়া (পরিকল্পনার অংশ ৮)।
 * ⓘ বিলটা বিক্রয়ের নিজের কাগজ; কার্ডে কেবল তার সূত্র।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t): void {
            if (! Schema::hasColumn('svc_job_cards', 'sales_invoice_id')) {
                $t->foreignId('sales_invoice_id')->nullable()->after('claim_note')->constrained('sal_invoices')->nullOnDelete();
                $t->timestamp('billed_at')->nullable()->after('sales_invoice_id');
                $t->timestamp('delivered_at')->nullable()->after('billed_at');
                $t->foreignId('delivered_by')->nullable()->after('delivered_at')->constrained('users')->nullOnDelete();
                $t->string('collected_by', 120)->nullable()->after('delivered_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t): void {
            if (Schema::hasColumn('svc_job_cards', 'sales_invoice_id')) {
                $t->dropConstrainedForeignId('sales_invoice_id');
                $t->dropConstrainedForeignId('delivered_by');
                $t->dropColumn(['billed_at', 'delivered_at', 'collected_by']);
            }
        });
    }
};
