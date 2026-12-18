<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM দ্বিতীয় ফাঁক ১ (২০ ডিসেম্বর ২০২৬): ধাপের শর্ত — কোন ধাপে ঢুকতে কোন ঘর ভরা চাই (SF Path, Zoho Blueprint,
 * HubSpot-এর ধাপের জরুরি ঘর), আর ধাপ বদলের খাতা — কে কখন সরাল, আগের ধাপে কত দিন ছিল ([[StageGates]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_stage_rules')) {
            Schema::create('crm_stage_rules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmsr_co_b_fk')->cascadeOnDelete();
                $table->foreignId('stage_id')->constrained('sal_opportunity_stages', 'id', 'crmsr_st_fk')->cascadeOnDelete();
                $table->string('field', 30);
                $table->timestamps();

                $table->unique(['company_id', 'stage_id', 'field'], 'crmsr_uq');
            });
        }

        if (! Schema::hasTable('crm_stage_moves')) {
            Schema::create('crm_stage_moves', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmsm_co_b_fk')->cascadeOnDelete();
                $table->foreignId('opportunity_id')->constrained('sal_opportunities', 'id', 'crmsm_op_fk')->cascadeOnDelete();
                $table->foreignId('from_stage_id')->nullable()->constrained('sal_opportunity_stages', 'id', 'crmsm_fr_fk')->nullOnDelete();
                $table->foreignId('to_stage_id')->nullable()->constrained('sal_opportunity_stages', 'id', 'crmsm_to_fk')->nullOnDelete();
                $table->foreignId('moved_by')->nullable()->constrained('users', 'id', 'crmsm_us_fk')->nullOnDelete();
                $table->timestamp('moved_at');
                $table->unsignedInteger('days_in_from')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'opportunity_id', 'moved_at'], 'crmsm_op_ix');
                $table->index(['company_id', 'moved_at'], 'crmsm_at_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_stage_moves');
        Schema::dropIfExists('crm_stage_rules');
    }
};
