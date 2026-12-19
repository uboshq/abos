<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — ফ্র্যাঞ্চাইজ (মালিকের পরিকল্পনা v3.0, অংশ ৪; B0 নকশা ১.৪):
 *   চুক্তি (ছয় ধরন: unit, multi, area, master, conversion, management), তথ্যপত্র আর ভাবার সময়, মাসের রয়্যালটি,
 *   অন্য কোম্পানির দোকানে প্যাকেজ/গিফট ব্যবহার (ক্রস-রিডেম্পশন), মান-পরিদর্শন।
 * ⓘ প্রতিটা ফ্র্যাঞ্চাইজি নিজেই আলাদা Company — খাতা কখনো মেশে না; এখানে কেবল চুক্তির শর্ত আর হিসাবের সারি।
 * ⓘ FK-র নাম সারা MySQL-এ এক — সবগুলো bwfr*_ দিয়ে শুরু।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_franchise_agreements')) {
            Schema::create('bw_franchise_agreements', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwfra_company_fk')->cascadeOnDelete(); // ফ্র্যাঞ্চাইজর
                $t->foreignId('franchisee_company_id')->constrained('companies', 'id', 'bwfra_franchisee_fk')->restrictOnDelete();
                $t->foreignId('parent_agreement_id')->nullable()->constrained('bw_franchise_agreements', 'id', 'bwfra_parent_fk')->nullOnDelete(); // মাস্টারের নিচের দোকান
                $t->string('document_no', 40);
                $t->string('type', 16);
                $t->json('territory')->nullable();
                $t->boolean('exclusive')->default(false);
                $t->json('opening_schedule')->nullable();
                $t->decimal('initial_fee', 18, 4)->default(0);
                $t->json('royalty');
                $t->decimal('marketing_percent', 7, 4)->default(0);
                $t->decimal('master_share_percent', 7, 4)->nullable();
                $t->decimal('management_fee_percent', 7, 4)->nullable();
                $t->decimal('profit_share_percent', 7, 4)->nullable();
                $t->string('price_mode', 10)->default('suggested');
                $t->string('data_sharing', 16)->default('none');
                $t->string('exit_data', 16)->default('franchisee');
                $t->date('starts_on');
                $t->date('ends_on')->nullable();
                $t->string('renewal_terms', 300)->nullable();
                $t->string('state', 12)->default('draft');
                $t->date('signed_on')->nullable();
                $t->string('end_reason', 200)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwfra_created_by_fk')->nullOnDelete();
                $t->timestamps();

                $t->unique(['company_id', 'document_no'], 'bwfra_doc_unique');
                $t->index(['company_id', 'state'], 'bwfra_state');
            });
        }

        if (! Schema::hasTable('bw_franchise_disclosures')) {
            Schema::create('bw_franchise_disclosures', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwfrd_company_fk')->cascadeOnDelete();
                $t->foreignId('agreement_id')->constrained('bw_franchise_agreements', 'id', 'bwfrd_agreement_fk')->cascadeOnDelete();
                $t->string('version', 40);
                $t->foreignId('attachment_id')->nullable()->constrained('attachments', 'id', 'bwfrd_attachment_fk')->nullOnDelete();
                $t->date('given_on');
                $t->date('acknowledged_on')->nullable();
                $t->unsignedSmallInteger('cooling_days');
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwfrd_created_by_fk')->nullOnDelete();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('bw_royalty_runs')) {
            Schema::create('bw_royalty_runs', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwfrr_company_fk')->cascadeOnDelete();
                $t->foreignId('agreement_id')->constrained('bw_franchise_agreements', 'id', 'bwfrr_agreement_fk')->restrictOnDelete();
                $t->char('period', 7); // YYYY-MM
                $t->decimal('net_sales', 18, 4)->default(0);
                $t->decimal('royalty', 18, 4)->default(0);
                $t->decimal('marketing', 18, 4)->default(0);
                $t->decimal('master_share', 18, 4)->default(0);
                $t->decimal('vat', 18, 4)->default(0);
                $t->decimal('wht', 18, 4)->default(0);
                $t->decimal('total_due', 18, 4)->default(0);
                $t->json('workings')->nullable();
                $t->string('state', 10)->default('draft');
                $t->foreignId('sales_invoice_id')->nullable()->constrained('sal_invoices', 'id', 'bwfrr_invoice_fk')->nullOnDelete();
                $t->foreignId('approved_by')->nullable()->constrained('users', 'id', 'bwfrr_approved_by_fk')->nullOnDelete();
                $t->timestamp('approved_at')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwfrr_created_by_fk')->nullOnDelete();
                $t->timestamps();

                $t->unique(['agreement_id', 'period'], 'bwfrr_once');
            });
        }

        if (! Schema::hasTable('bw_cross_redemptions')) {
            Schema::create('bw_cross_redemptions', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwfrx_company_fk')->cascadeOnDelete(); // দায় যার (বিক্রেতা)
                $t->foreignId('to_company_id')->constrained('companies', 'id', 'bwfrx_to_company_fk')->restrictOnDelete(); // সেবা দিল যে
                $t->foreignId('to_branch_id')->nullable()->constrained('branches', 'id', 'bwfrx_to_branch_fk')->nullOnDelete();
                $t->string('kind', 12); // package | gift | membership
                $t->unsignedBigInteger('source_id')->nullable();
                $t->string('reference', 60)->nullable();
                $t->decimal('value', 18, 4);
                $t->decimal('rate_percent', 7, 4);
                $t->decimal('payable', 18, 4);
                $t->char('period', 7);
                $t->timestamp('redeemed_at');
                $t->string('statement_no', 40)->nullable();
                $t->timestamp('settled_at')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwfrx_created_by_fk')->nullOnDelete();
                $t->timestamps();

                $t->index(['company_id', 'to_company_id', 'period'], 'bwfrx_pair_period');
            });
        }

        if (! Schema::hasTable('bw_inspection_checklists')) {
            Schema::create('bw_inspection_checklists', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwfrc_company_fk')->cascadeOnDelete();
                $t->string('name', 120);
                $t->json('items'); // [{text, weight}]
                $t->boolean('active')->default(true);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('bw_inspections')) {
            Schema::create('bw_inspections', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwfri_company_fk')->cascadeOnDelete(); // পরিদর্শক কোম্পানি
                $t->foreignId('agreement_id')->nullable()->constrained('bw_franchise_agreements', 'id', 'bwfri_agreement_fk')->nullOnDelete();
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwfri_branch_fk')->restrictOnDelete();
                $t->foreignId('checklist_id')->constrained('bw_inspection_checklists', 'id', 'bwfri_checklist_fk')->restrictOnDelete();
                $t->json('answers');
                $t->decimal('score', 5, 2);
                $t->string('note', 500)->nullable();
                $t->foreignId('inspected_by')->nullable()->constrained('users', 'id', 'bwfri_by_fk')->nullOnDelete();
                $t->timestamp('inspected_at');
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_inspections');
        Schema::dropIfExists('bw_inspection_checklists');
        Schema::dropIfExists('bw_cross_redemptions');
        Schema::dropIfExists('bw_royalty_runs');
        Schema::dropIfExists('bw_franchise_disclosures');
        Schema::dropIfExists('bw_franchise_agreements');
    }
};
