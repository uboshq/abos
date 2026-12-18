<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৭ — সুযোগের সারির আয়ের কিস্তি (SF Revenue Schedules): এক সারির টাকা কয় মাসে, কোন মাসে কত।
 *
 * ⓘ টাকা পয়সায় সমান ভাগ, বাকি পয়সা প্রথম মাসগুলোয় — যোগ ঠিক সারির টাকা। এটা পরিকল্পনা, খাতা নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_revenue_schedules')) {
            Schema::create('crm_revenue_schedules', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('opportunity_id')->constrained('sal_opportunities', 'id', 'crmrs_op_fk')->cascadeOnDelete();
                $table->foreignId('line_id')->constrained('sal_opportunity_lines', 'id', 'crmrs_ln_fk')->cascadeOnDelete();
                $table->date('month');
                $table->decimal('amount', 18, 4);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['line_id', 'month'], 'crmrs_line_month_uq');
                $table->index(['company_id', 'month'], 'crmrs_co_month_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_revenue_schedules');
    }
};
