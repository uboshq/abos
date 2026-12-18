<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — কমিশন (মালিকের পরিকল্পনা ৭/১২ আর ৭ক; নকশা ১.৩): পরিকল্পনা (নিয়ম json), কর্মীর পাওনার ধরন
 *   (বেতনভুক্ত কর্মী / চেয়ার-ভাড়া / ফ্রিল্যান্স) আর কমিশনের সারি — হিসাব Core-এর কমিশন ইঞ্জিনে ([[CommissionEngine]])।
 * ⓘ সারি মোছে না: ফেরত হলে উল্টো সারি; একই উৎস দুবার নয় (unique)। FK bwcm*_।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_commission_plans')) {
            Schema::create('bw_commission_plans', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwcmp_company_fk')->cascadeOnDelete();
                $t->string('name', 120);
                $t->json('rules');
                $t->boolean('active')->default(true);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('bw_pay_terms')) {
            Schema::create('bw_pay_terms', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwcmt_company_fk')->cascadeOnDelete();
                $t->foreignId('professional_id')->constrained('bw_professionals', 'id', 'bwcmt_professional_fk')->cascadeOnDelete();
                $t->foreignId('plan_id')->nullable()->constrained('bw_commission_plans', 'id', 'bwcmt_plan_fk')->nullOnDelete();
                // ⓘ ধরন (staff | chair_rental | freelance) bw_professionals.engagement-এ — এক জিনিস এক জায়গায়; এখানে কেবল হার/ভাড়া
                $t->decimal('rent_amount', 18, 4)->nullable();
                $t->decimal('freelance_percent', 7, 4)->nullable();
                $t->json('rules')->nullable(); // ⓘ কর্মীর নিজের নিয়ম — পরিকল্পনার ওপরে বসে (সবচেয়ে নির্দিষ্টটা জেতে)
                $t->timestamps();

                $t->unique('professional_id', 'bwcmt_one');
            });
        }

        if (! Schema::hasTable('bw_commission_lines')) {
            Schema::create('bw_commission_lines', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwcml_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'bwcml_branch_fk')->nullOnDelete();
                $t->foreignId('professional_id')->constrained('bw_professionals', 'id', 'bwcml_professional_fk')->restrictOnDelete();
                $t->string('source', 12); // service | product | tip | tier | target | rebook | rent | freelance
                $t->string('source_ref', 60);
                $t->decimal('base', 18, 4)->default(0);
                $t->decimal('amount', 18, 4);
                $t->char('period', 7);
                $t->string('state', 10)->default('open'); // open | approved | paid
                $t->string('payroll_ref', 60)->nullable(); // payroll:<run> বা payout:<voucher> (ফ্রিল্যান্স)
                $t->string('accrual_ref', 60)->nullable(); // ফ্রিল্যান্স: মাস বন্ধে খাতায় তোলা ভাউচার
                $t->string('note', 200)->nullable();
                $t->foreignId('approved_by')->nullable()->constrained('users', 'id', 'bwcml_approved_by_fk')->nullOnDelete();
                $t->timestamp('approved_at')->nullable();
                $t->timestamps();

                $t->unique(['professional_id', 'source', 'source_ref'], 'bwcml_once');
                $t->index(['company_id', 'period', 'state'], 'bwcml_period_state');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_commission_lines');
        Schema::dropIfExists('bw_pay_terms');
        Schema::dropIfExists('bw_commission_plans');
    }
};
