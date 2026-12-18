<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * অভিযোগ থেকে পণ্য-ফেরত (RMA) — CRM ফাঁক-তালিকা।
 *
 *  - crm_ticket_returns: কোন অভিযোগে কোন বিক্রয়-ফেরত (Sales-এর নিজের ফেরতের কাগজ — দ্বিতীয় ফেরত-খাতা নয়)।
 *    একটা ফেরত একটাই অভিযোগে। Sales CRM-কে চেনে না; জোড়টা CRM-এর দিকেই থাকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_ticket_returns')) {
            Schema::create('crm_ticket_returns', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmtrt_co_fk')->cascadeOnDelete();
                $table->foreignId('ticket_id')->constrained('crm_tickets', 'id', 'crmtrt_tk_fk')->cascadeOnDelete();
                $table->foreignId('sales_return_id')->constrained('sal_returns', 'id', 'crmtrt_ret_fk')->cascadeOnDelete();
                $table->foreignId('linked_by')->nullable()->constrained('users', 'id', 'crmtrt_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique('sales_return_id', 'crmtrt_ret_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_ticket_returns');
    }
};
