<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM ধাপ C3+ (১৬ ডিসেম্বর ২০২৬; আন্তর্জাতিক মানের ফাঁক): সেবা চুক্তি ও নবায়ন, জরিপ (CSAT/NPS), জ্ঞানভাণ্ডার —
 * NEXUS-এর crm_service_contracts, crm_contract_sla, crm_ticket_entitlements, crm_contract_settings, crm_surveys,
 * crm_survey_settings, crm_kb_articles-এর গড়ন থেকে (nexus-kit/crm)।
 *
 * ⓘ চুক্তির টাকা এখানে নয়: বিল হবে বিক্রির সেবা-বিলে (আগাম আয়), পরে জোড়া — CRM শুধু চুক্তি আর তার অধিকার রাখে।
 * ⛔ শাখা: চুক্তি আর জরিপ শাখার গ্রাহক-ID ধরে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_contract_settings')) {
            Schema::create('crm_contract_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmcs_co_fk')->cascadeOnDelete();
                $table->unsignedSmallInteger('renew_days_before')->default(30);
                $table->decimal('renew_uplift_pct', 6, 2)->default(0);
                $table->boolean('draft_renewal')->default(false);
                $table->timestamps();

                $table->unique('company_id', 'crmcs_co_uq');
            });
        }

        if (! Schema::hasTable('crm_service_contracts')) {
            Schema::create('crm_service_contracts', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmsc_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmsc_br_fk')->restrictOnDelete();
                $table->string('document_no', 30);
                $table->foreignId('customer_id')->constrained('customers', 'id', 'crmsc_cus_fk')->restrictOnDelete();
                $table->string('title', 200);
                $table->date('starts_on');
                $table->date('ends_on');
                /* ⓘ draft, active, expired, cancelled */
                $table->string('status', 10)->default('draft');
                $table->decimal('value', 18, 4)->default(0);
                /* ⓘ once, month, quarter, half_year, year */
                $table->string('bill_every', 10)->default('year');
                $table->foreignId('owner_user_id')->nullable()->constrained('users', 'id', 'crmsc_own_fk')->nullOnDelete();
                $table->unsignedSmallInteger('visits_per_year')->nullable();
                /* ⓘ খালি = সীমা নেই */
                $table->unsignedInteger('tickets_limit')->nullable();
                $table->boolean('parts_covered')->default(false);
                $table->boolean('labour_covered')->default(true);
                $table->boolean('auto_renew')->default(false);
                $table->foreignId('renewal_of_id')->nullable()->constrained('crm_service_contracts', 'id', 'crmsc_ren_fk')->nullOnDelete();
                $table->timestamp('renewal_told_at')->nullable();
                $table->text('notes')->nullable();
                $table->string('cancel_reason', 500)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmsc_cb_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'document_no'], 'crmsc_no_uq');
                $table->unique('renewal_of_id', 'crmsc_ren_uq');
                $table->index(['customer_id', 'status', 'ends_on'], 'crmsc_cover_ix');
            });
        }

        if (! Schema::hasTable('crm_contract_sla')) {
            Schema::create('crm_contract_sla', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmcsl_co_fk')->cascadeOnDelete();
                $table->foreignId('contract_id')->constrained('crm_service_contracts', 'id', 'crmcsl_c_fk')->cascadeOnDelete();
                $table->string('priority', 10);
                $table->unsignedSmallInteger('first_hours');
                $table->unsignedSmallInteger('resolve_hours');
                $table->timestamps();

                $table->unique(['contract_id', 'priority'], 'crmcsl_uq');
            });
        }

        if (! Schema::hasTable('crm_ticket_entitlements')) {
            Schema::create('crm_ticket_entitlements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmte2_co_fk')->cascadeOnDelete();
                $table->foreignId('ticket_id')->constrained('crm_tickets', 'id', 'crmte2_tk_fk')->cascadeOnDelete();
                $table->foreignId('contract_id')->nullable()->constrained('crm_service_contracts', 'id', 'crmte2_c_fk')->nullOnDelete();
                /* ⓘ covered, exhausted (সীমা শেষ — টাকা লাগবে), overridden (চুক্তির বাইরে, কারণসহ) */
                $table->string('state', 10);
                $table->string('reason', 500)->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users', 'id', 'crmte2_by_fk')->nullOnDelete();
                $table->timestamp('decided_at');

                $table->unique('ticket_id', 'crmte2_tk_uq');
            });
        }

        if (! Schema::hasTable('crm_survey_settings')) {
            Schema::create('crm_survey_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmss_co_fk')->cascadeOnDelete();
                $table->boolean('csat_enabled')->default(true);
                $table->unsignedSmallInteger('csat_delay_hours')->default(2);
                $table->unsignedTinyInteger('csat_low_score')->default(2);
                $table->boolean('nps_enabled')->default(false);
                $table->unsignedSmallInteger('nps_active_days')->default(90);
                $table->unsignedTinyInteger('nps_per_year')->default(2);
                $table->unsignedTinyInteger('nps_low_score')->default(6);
                $table->unsignedSmallInteger('fatigue_days')->default(30);
                $table->unsignedSmallInteger('expires_days')->default(7);
                $table->timestamps();

                $table->unique('company_id', 'crmss_co_uq');
            });
        }

        if (! Schema::hasTable('crm_surveys')) {
            Schema::create('crm_surveys', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmsv_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'crmsv_br_fk')->nullOnDelete();
                /* ⓘ csat, nps */
                $table->string('kind', 4);
                $table->foreignId('customer_id')->nullable()->constrained('customers', 'id', 'crmsv_cus_fk')->nullOnDelete();
                $table->string('mobile', 30)->nullable();
                $table->foreignId('ticket_id')->nullable()->constrained('crm_tickets', 'id', 'crmsv_tk_fk')->nullOnDelete();
                $table->foreignId('owner_user_id')->nullable()->constrained('users', 'id', 'crmsv_own_fk')->nullOnDelete();
                $table->string('token', 64)->nullable();
                /* ⓘ ready (লিংক তৈরি, পাঠানো হবে ইনবক্সের ধাপে), sent, answered, expired, skipped */
                $table->string('status', 10);
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->unsignedTinyInteger('score')->nullable();
                $table->text('comment')->nullable();
                $table->foreignId('followup_activity_id')->nullable()->constrained('crm_activities', 'id', 'crmsv_act_fk')->nullOnDelete();
                $table->string('skip_reason', 40)->nullable();
                $table->timestamps();

                $table->unique('token', 'crmsv_token_uq');
                $table->unique(['ticket_id', 'kind'], 'crmsv_tk_uq');
                $table->index(['customer_id', 'created_at'], 'crmsv_cus_ix');
            });
        }

        if (! Schema::hasTable('crm_kb_articles')) {
            Schema::create('crm_kb_articles', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmkb_co_fk')->cascadeOnDelete();
                $table->string('title', 255);
                $table->string('category', 80)->nullable();
                $table->longText('body');
                /* ⓘ draft, published, retired */
                $table->string('status', 10)->default('draft');
                $table->boolean('for_customers')->default(false);
                $table->unsignedInteger('views')->default(0);
                $table->unsignedInteger('helpful')->default(0);
                $table->unsignedInteger('not_helpful')->default(0);
                $table->timestamp('published_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmkb_cb_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'status', 'for_customers'], 'crmkb_pub_ix');
            });
        }
    }

    public function down(): void
    {
        foreach (['crm_kb_articles', 'crm_surveys', 'crm_survey_settings', 'crm_ticket_entitlements', 'crm_contract_sla',
            'crm_service_contracts', 'crm_contract_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
