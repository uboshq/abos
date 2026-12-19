<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৯ — হারানো ডিল ফেরানোর সারি (HubSpot closed-lost nurture; [[WinBack]])।
 *
 *  - crm_winback_rules: শাখা, হারানোর কারণের শব্দ (খালি = যেকোনো কারণ), কত দিন পরে — বিক্রয়কর্মীর হাতে আবার যোগাযোগের কাজ।
 *  - crm_winback_reminders: কোন ডিলের জন্য কাজ বসল — প্রতি ডিলে একবারই।
 * ⛔ শাখা বাধ্যতামূলক; ডিলের গ্রাহক সেই শাখার। নিজে থেকে কোনো বার্তা গ্রাহকের কাছে যায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_winback_rules')) {
            Schema::create('crm_winback_rules', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmwb_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmwb_br_fk')->cascadeOnDelete();
                $table->string('reason', 120)->nullable();
                $table->unsignedSmallInteger('days');
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmwb_by_fk')->nullOnDelete();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('crm_winback_reminders')) {
            Schema::create('crm_winback_reminders', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmwbr_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmwbr_br_fk')->cascadeOnDelete();
                $table->foreignId('rule_id')->constrained('crm_winback_rules', 'id', 'crmwbr_rule_fk')->cascadeOnDelete();
                $table->foreignId('opportunity_id')->constrained('sal_opportunities', 'id', 'crmwbr_opp_fk')->cascadeOnDelete();
                $table->foreignId('activity_id')->nullable()->constrained('crm_activities', 'id', 'crmwbr_act_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['opportunity_id'], 'crmwbr_opp_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_winback_reminders');
        Schema::dropIfExists('crm_winback_rules');
    }
};
