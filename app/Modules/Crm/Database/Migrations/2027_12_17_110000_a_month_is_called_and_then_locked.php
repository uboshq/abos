<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM ধাপ C6 (১৭ ডিসেম্বর ২০২৬): বিক্রির পূর্বাভাস — ধাপের শ্রেণি, কর্মীর নিজের অনুমান ও ম্যানেজারের বদল,
 * রোজকার ছবি, মাসশেষে তালা। NEXUS-এর crm_forecast_categories / _calls / _snapshot_lines / _finals থেকে (nexus-kit/crm)।
 *
 * ⓘ লক্ষ্য আর কমিশন এখানে নয় — ABOS-এর Sales-এ আগে থেকেই আছে (ইঞ্জিন একটাই)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_forecast_categories')) {
            Schema::create('crm_forecast_categories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmfc_co_fk')->cascadeOnDelete();
                $table->foreignId('stage_id')->constrained('sal_opportunity_stages', 'id', 'crmfc_st_fk')->cascadeOnDelete();
                $table->string('category', 12);
                $table->timestamps();

                $table->unique(['company_id', 'stage_id'], 'crmfc_uq');
            });
        }

        if (! Schema::hasTable('crm_forecast_calls')) {
            Schema::create('crm_forecast_calls', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmfk_co_fk')->cascadeOnDelete();
                $table->date('month');
                $table->foreignId('subject_user_id')->constrained('users', 'id', 'crmfk_sub_fk')->cascadeOnDelete();
                $table->string('category', 12);
                $table->decimal('amount', 18, 2);
                $table->string('reason', 500)->nullable();
                $table->foreignId('made_by_user_id')->constrained('users', 'id', 'crmfk_by_fk')->restrictOnDelete();
                $table->timestamp('made_at');

                $table->index(['company_id', 'month', 'subject_user_id'], 'crmfk_ix');
            });
        }

        if (! Schema::hasTable('crm_forecast_snapshot_lines')) {
            Schema::create('crm_forecast_snapshot_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmfs_co_b_fk')->cascadeOnDelete();
                $table->date('taken_on');
                $table->foreignId('opportunity_id')->constrained('sal_opportunities', 'id', 'crmfs_op_fk')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users', 'id', 'crmfs_us_fk')->cascadeOnDelete();
                $table->date('close_month');
                $table->string('category', 12);
                $table->decimal('amount', 18, 2);
                $table->decimal('weighted', 18, 2);

                $table->unique(['company_id', 'taken_on', 'opportunity_id', 'user_id'], 'crmfs_uq');
            });
        }

        if (! Schema::hasTable('crm_forecast_finals')) {
            Schema::create('crm_forecast_finals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmff_co_fk')->cascadeOnDelete();
                $table->date('month');
                $table->foreignId('user_id')->constrained('users', 'id', 'crmff_us_fk')->cascadeOnDelete();
                $table->decimal('won', 18, 2);
                $table->decimal('pipeline_commit', 18, 2);
                $table->decimal('own_call', 18, 2)->nullable();
                $table->decimal('adjusted', 18, 2)->nullable();
                $table->decimal('final_amount', 18, 2);
                $table->timestamp('locked_at');

                $table->unique(['company_id', 'month', 'user_id'], 'crmff_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_forecast_finals');
        Schema::dropIfExists('crm_forecast_snapshot_lines');
        Schema::dropIfExists('crm_forecast_calls');
        Schema::dropIfExists('crm_forecast_categories');
    }
};
