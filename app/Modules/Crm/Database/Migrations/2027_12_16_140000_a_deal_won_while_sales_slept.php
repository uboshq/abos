<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM আলাদা পণ্য (মালিক, ১৬ ডিসেম্বর ২০২৬): জেতা চুক্তি — গৃহীত কোটেশন, CRM-এর নিজের খাতায় ([[WonDeals]])।
 *
 * ⭐ বিক্রি চালু থাকলে কোটেশন সাথে সাথে বিক্রয় আদেশ হয়, আর এখানে সারিটা আদেশের সাথে বাঁধা থাকে (ordered)।
 * ⭐ বিক্রি বন্ধ থাকলে সারিটা অপেক্ষায় থাকে (waiting)। পরে বিক্রি চালু হলে প্রতিটা একবারই আদেশ হয়।
 * ⛔ দুইবার নয়: `quotation_id` ইউনিক, `sales_order_id` ইউনিক, আর sal_orders.sales_quotation_id-ও ইউনিক।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_won_deals')) {
            Schema::create('crm_won_deals', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmwd_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'crmwd_br_fk')->nullOnDelete();
                $table->foreignId('quotation_id')->constrained('sal_quotations', 'id', 'crmwd_q_fk')->restrictOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'crmwd_cus_fk')->restrictOnDelete();
                $table->foreignId('opportunity_id')->nullable()->constrained('sal_opportunities', 'id', 'crmwd_opp_fk')->nullOnDelete();
                $table->date('won_on');
                $table->decimal('total', 18, 4);
                /* ⓘ waiting, ordered, cancelled */
                $table->string('status', 10)->default('waiting');
                $table->foreignId('sales_order_id')->nullable()->constrained('sal_orders', 'id', 'crmwd_so_fk')->restrictOnDelete();
                $table->timestamp('handed_over_at')->nullable();
                $table->string('last_refusal', 500)->nullable();
                $table->foreignId('won_by')->nullable()->constrained('users', 'id', 'crmwd_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique('quotation_id', 'crmwd_q_uq');
                $table->unique('sales_order_id', 'crmwd_so_uq');
                $table->index(['company_id', 'status'], 'crmwd_status_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_won_deals');
    }
};
