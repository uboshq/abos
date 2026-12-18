<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM ধাপ C5 (১৭ ডিসেম্বর ২০২৬): ভাগ (segment), প্রচারণা (A/B সহ), আর ওয়েব-ফর্ম থেকে লিড —
 * NEXUS-এর crm_segments, crm_segment_members, crm_campaigns-এর গড়ন থেকে (nexus-kit/crm)।
 *
 * ⓘ পাঠানো CRM নিজে করে না: SMS যায় ABOS-এর SmsOutbox দিয়ে; প্রচারের আগে সম্মতি দেখা হয় ConsentRegister-এ।
 * ⛔ শাখা: ভাগের সদস্য শাখার গ্রাহক-ID; প্রচারণা এক শাখার।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_segments')) {
            Schema::create('crm_segments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmsg_co_fk')->cascadeOnDelete();
                $table->string('name', 150);
                $table->string('kind', 8)->default('dynamic');
                $table->json('rules')->nullable();
                $table->unsignedInteger('last_count')->nullable();
                $table->timestamp('counted_at')->nullable();
                $table->timestamp('retired_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmsg_by_fk')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('crm_segment_members')) {
            Schema::create('crm_segment_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmsm_co_fk')->cascadeOnDelete();
                $table->foreignId('segment_id')->constrained('crm_segments', 'id', 'crmsm_sg_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'crmsm_cus_fk')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['segment_id', 'customer_id'], 'crmsm_uq');
            });
        }

        if (! Schema::hasTable('crm_campaigns')) {
            Schema::create('crm_campaigns', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmcp_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmcp_br_fk')->restrictOnDelete();
                $table->string('document_no', 30);
                $table->string('name', 150);
                $table->foreignId('segment_id')->constrained('crm_segments', 'id', 'crmcp_sg_fk')->restrictOnDelete();
                $table->string('road', 10)->default('sms');
                $table->string('subject', 200)->nullable();
                $table->text('body');
                $table->text('body_b')->nullable();
                $table->unsignedTinyInteger('ab_share')->nullable();
                $table->string('ab_winner', 1)->nullable();
                $table->timestamp('send_at')->nullable();
                $table->string('status', 16)->default('draft');
                $table->unsignedInteger('planned')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users', 'id', 'crmcp_ap_fk')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->string('cancel_reason', 500)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmcp_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'document_no'], 'crmcp_no_uq');
            });
        }

        if (! Schema::hasTable('crm_campaign_sends')) {
            Schema::create('crm_campaign_sends', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmcs2_co_fk')->cascadeOnDelete();
                $table->foreignId('campaign_id')->constrained('crm_campaigns', 'id', 'crmcs2_cp_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'crmcs2_cus_fk')->cascadeOnDelete();
                $table->string('variant', 1)->default('a');
                $table->string('address', 320)->nullable();
                $table->string('status', 10);
                $table->string('skip_reason', 30)->nullable();
                $table->unsignedBigInteger('sms_outbox_id')->nullable();
                $table->timestamp('at');

                $table->unique(['campaign_id', 'customer_id'], 'crmcs2_uq');
            });
        }

        if (! Schema::hasTable('crm_web_forms')) {
            Schema::create('crm_web_forms', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmwf_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmwf_br_fk')->restrictOnDelete();
                $table->string('name', 150);
                $table->string('token', 40)->unique('crmwf_tok_uq');
                $table->string('consent_text', 500)->nullable();
                $table->string('thank_you', 500)->nullable();
                $table->unsignedSmallInteger('per_hour_limit')->default(5);
                $table->boolean('is_active')->default(true);
                $table->foreignId('owner_user_id')->constrained('users', 'id', 'crmwf_own_fk')->restrictOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('crm_web_form_entries')) {
            Schema::create('crm_web_form_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmwe_co_fk')->cascadeOnDelete();
                $table->foreignId('form_id')->constrained('crm_web_forms', 'id', 'crmwe_wf_fk')->cascadeOnDelete();
                $table->json('payload');
                $table->string('ip_hash', 64)->nullable();
                $table->string('status', 10);
                $table->foreignId('lead_id')->nullable()->constrained('sal_leads', 'id', 'crmwe_ld_fk')->nullOnDelete();
                $table->timestamp('at');

                $table->index(['form_id', 'ip_hash', 'at'], 'crmwe_rate_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_web_form_entries');
        Schema::dropIfExists('crm_web_forms');
        Schema::dropIfExists('crm_campaign_sends');
        Schema::dropIfExists('crm_campaigns');
        Schema::dropIfExists('crm_segment_members');
        Schema::dropIfExists('crm_segments');
    }
};
