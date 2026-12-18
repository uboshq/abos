<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM ধাপ C2 (১৬ ডিসেম্বর ২০২৬): বিক্রির পাইপলাইনের ভিত — NEXUS-এর গড়ন থেকে (nexus-kit/crm/tables/crm.json)।
 *
 *  - crm_score_rules: লিডের স্কোরের নিয়ম, কোম্পানির নিজের (কোড + পয়েন্ট)।
 *  - crm_lead_assignment_rules / _members: নতুন লিড কার হাতে যাবে — উৎস ও এলাকা ধরে; একজন, পালা করে, বা কম ভার।
 *  - crm_activities: মিটিং, ফোন, করণীয়, ভিজিট — লিড, গ্রাহক, সুযোগ বা কোটেশনের সাথে বাঁধা।
 *  - crm_opportunity_competitors / _splits: সুযোগে কে প্রতিযোগী, আর বিক্রির কৃতিত্ব দলে কীভাবে ভাগ (মোট ১০০%)।
 *  - crm_followup_sequences / _steps / _runs: ফলো-আপের ধারা — ক দিন পরে কোন কাজ।
 *
 * ⛔ শাখা: কাজ আর ধারার চলা শাখা ধরে রাখা (`branch_id`), গ্রাহক যেমন শাখার।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_score_rules')) {
            Schema::create('crm_score_rules', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmsr_co_fk')->cascadeOnDelete();
                /* ⓘ HAS_MOBILE, HAS_EMAIL, HAS_ORGANISATION, HAS_BUDGET, DECISION_MAKER, HAS_NEED, BUYING_30_DAYS,
                   BUYING_90_DAYS, HAS_VALUE, বা SOURCE_<উৎস> — [[LeadScoring::meets()]] */
                $table->string('code', 40);
                $table->string('name_en', 80);
                $table->string('name_bn', 80)->nullable();
                $table->integer('points');
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['company_id', 'code'], 'crmsr_code_uq');
            });
        }

        if (! Schema::hasTable('crm_lead_assignment_rules')) {
            Schema::create('crm_lead_assignment_rules', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmar_co_fk')->cascadeOnDelete();
                $table->string('name', 120);
                $table->unsignedInteger('sort_order')->default(100);
                $table->boolean('is_active')->default(true);
                /* ⓘ খালি = যেকোনো উৎস / যেকোনো এলাকা; এলাকা ধরলে তার নিচের এলাকাও */
                $table->string('source', 30)->nullable();
                $table->foreignId('location_id')->nullable()->constrained('mdm_locations', 'id', 'crmar_loc_fk')->nullOnDelete();
                /* ⓘ one_person, round_robin, least_loaded */
                $table->string('method', 16);
                $table->foreignId('last_assigned_user_id')->nullable()->constrained('users', 'id', 'crmar_last_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'is_active', 'sort_order'], 'crmar_order_ix');
            });
        }

        if (! Schema::hasTable('crm_lead_assignment_members')) {
            Schema::create('crm_lead_assignment_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmam_co_fk')->cascadeOnDelete();
                $table->foreignId('rule_id')->constrained('crm_lead_assignment_rules', 'id', 'crmam_rule_fk')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users', 'id', 'crmam_user_fk')->cascadeOnDelete();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['rule_id', 'user_id'], 'crmam_uq');
            });
        }

        if (! Schema::hasTable('crm_activities')) {
            Schema::create('crm_activities', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmac_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'crmac_br_fk')->nullOnDelete();
                /* ⓘ meeting, call, todo, visit */
                $table->string('kind', 10);
                $table->string('subject', 200);
                $table->dateTime('due_at');
                $table->unsignedInteger('duration_minutes')->nullable();
                $table->string('location', 200)->nullable();
                /* ⓘ ফোনে: in বা out */
                $table->string('call_direction', 3)->nullable();
                $table->foreignId('owner_user_id')->constrained('users', 'id', 'crmac_owner_fk')->restrictOnDelete();
                $table->foreignId('lead_id')->nullable()->constrained('sal_leads', 'id', 'crmac_lead_fk')->nullOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers', 'id', 'crmac_cust_fk')->nullOnDelete();
                $table->foreignId('opportunity_id')->nullable()->constrained('sal_opportunities', 'id', 'crmac_opp_fk')->nullOnDelete();
                $table->foreignId('quotation_id')->nullable()->constrained('sal_quotations', 'id', 'crmac_quo_fk')->nullOnDelete();
                /* ⓘ open, done, cancelled */
                $table->string('status', 10)->default('open');
                $table->string('outcome', 500)->nullable();
                $table->dateTime('done_at')->nullable();
                $table->string('description', 2000)->nullable();
                /* ⓘ ফলো-আপের ধারা থেকে এলে কোন চলা আর কোন ধাপ */
                $table->unsignedBigInteger('followup_run_id')->nullable();
                $table->unsignedInteger('followup_step_no')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmac_cby_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'owner_user_id', 'status', 'due_at'], 'crmac_owner_ix');
                $table->index(['company_id', 'customer_id', 'due_at'], 'crmac_cust_ix');
                $table->index(['company_id', 'lead_id'], 'crmac_lead_ix');
                $table->index(['company_id', 'opportunity_id'], 'crmac_opp_ix');
            });
        }

        if (! Schema::hasTable('crm_opportunity_competitors')) {
            Schema::create('crm_opportunity_competitors', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmoc_co_fk')->cascadeOnDelete();
                $table->foreignId('opportunity_id')->constrained('sal_opportunities', 'id', 'crmoc_opp_fk')->cascadeOnDelete();
                $table->string('competitor', 120);
                $table->decimal('their_price', 18, 4)->nullable();
                $table->string('note', 500)->nullable();
                $table->timestamps();

                $table->unique(['opportunity_id', 'competitor'], 'crmoc_uq');
            });
        }

        if (! Schema::hasTable('crm_opportunity_splits')) {
            Schema::create('crm_opportunity_splits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmos_co_fk')->cascadeOnDelete();
                $table->foreignId('opportunity_id')->constrained('sal_opportunities', 'id', 'crmos_opp_fk')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users', 'id', 'crmos_user_fk')->cascadeOnDelete();
                $table->decimal('share_pct', 5, 2);
                $table->timestamps();

                $table->unique(['opportunity_id', 'user_id'], 'crmos_uq');
            });
        }

        if (! Schema::hasTable('crm_followup_sequences')) {
            Schema::create('crm_followup_sequences', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmfs_co_fk')->cascadeOnDelete();
                $table->string('name', 120);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('crm_followup_steps')) {
            Schema::create('crm_followup_steps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmfst_co_fk')->cascadeOnDelete();
                $table->foreignId('sequence_id')->constrained('crm_followup_sequences', 'id', 'crmfst_seq_fk')->cascadeOnDelete();
                $table->unsignedInteger('step_no');
                /* ⓘ আগের ধাপের কত দিন পরে (প্রথম ধাপে: শুরুর কত দিন পরে) */
                $table->unsignedInteger('after_days');
                /* ⓘ call, todo, meeting, visit — ধাপটা একটা কাজ হয়ে বিক্রয়কর্মীর তালিকায় ওঠে */
                $table->string('kind', 10);
                $table->string('subject', 200);
                $table->string('message_text', 1000)->nullable();
                $table->timestamps();

                $table->unique(['sequence_id', 'step_no'], 'crmfst_uq');
            });
        }

        if (! Schema::hasTable('crm_followup_runs')) {
            Schema::create('crm_followup_runs', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmfr_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'crmfr_br_fk')->nullOnDelete();
                $table->foreignId('sequence_id')->constrained('crm_followup_sequences', 'id', 'crmfr_seq_fk')->cascadeOnDelete();
                $table->foreignId('lead_id')->nullable()->constrained('sal_leads', 'id', 'crmfr_lead_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers', 'id', 'crmfr_cust_fk')->cascadeOnDelete();
                $table->foreignId('owner_user_id')->constrained('users', 'id', 'crmfr_owner_fk')->restrictOnDelete();
                $table->unsignedInteger('next_step_no')->nullable();
                $table->date('next_due_on')->nullable();
                /* ⓘ running, done, stopped */
                $table->string('status', 10)->default('running');
                $table->string('stop_reason', 200)->nullable();
                $table->timestamps();

                $table->index(['company_id', 'status', 'next_due_on'], 'crmfr_due_ix');
            });
        }
    }

    public function down(): void
    {
        foreach (['crm_followup_runs', 'crm_followup_steps', 'crm_followup_sequences', 'crm_opportunity_splits',
            'crm_opportunity_competitors', 'crm_activities', 'crm_lead_assignment_members', 'crm_lead_assignment_rules',
            'crm_score_rules'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
