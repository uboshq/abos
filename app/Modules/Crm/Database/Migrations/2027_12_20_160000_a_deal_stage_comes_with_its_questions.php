<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM দ্বিতীয় ফাঁক ৫ (২০ ডিসেম্বর ২০২৬): প্লেবুক / গাইডেড সেলিং (HubSpot Playbooks, SF Path guidance) — ধাপ অনুযায়ী প্রশ্ন আর
 * পরামর্শ, উত্তর ডিলে জমা ([[Playbooks]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_playbooks')) {
            Schema::create('crm_playbooks', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmpb_co_fk')->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('guidance', 2000)->nullable();
                /* ⓘ null = সব খোলা ধাপে */
                $table->foreignId('stage_id')->nullable()->constrained('sal_opportunity_stages', 'id', 'crmpb_st_fk')->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmpb_us_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'is_active'], 'crmpb_co_ix');
            });
        }

        if (! Schema::hasTable('crm_playbook_questions')) {
            Schema::create('crm_playbook_questions', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmpq_co_fk')->cascadeOnDelete();
                $table->foreignId('playbook_id')->constrained('crm_playbooks', 'id', 'crmpq_pb_fk')->cascadeOnDelete();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->string('question', 300);
                /* ⓘ text, yes_no, choice */
                $table->string('kind', 10)->default('text');
                $table->string('choices', 1000)->nullable();
                $table->boolean('is_required')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('crm_playbook_answers')) {
            Schema::create('crm_playbook_answers', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmpa_co_fk')->cascadeOnDelete();
                $table->foreignId('playbook_id')->constrained('crm_playbooks', 'id', 'crmpa_pb_fk')->cascadeOnDelete();
                $table->foreignId('question_id')->constrained('crm_playbook_questions', 'id', 'crmpa_q_fk')->cascadeOnDelete();
                $table->foreignId('opportunity_id')->constrained('sal_opportunities', 'id', 'crmpa_op_fk')->cascadeOnDelete();
                $table->string('answer', 2000);
                $table->foreignId('answered_by')->nullable()->constrained('users', 'id', 'crmpa_us_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['question_id', 'opportunity_id'], 'crmpa_uq');
                $table->index(['company_id', 'opportunity_id'], 'crmpa_op_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_playbook_answers');
        Schema::dropIfExists('crm_playbook_questions');
        Schema::dropIfExists('crm_playbooks');
    }
};
