<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM বাড়তি অংশ (১৭ ডিসেম্বর ২০২৬; আন্তর্জাতিক মানের ফাঁক, C2+):
 * - এলাকা (territory): ABOS-এর এলাকার গাছের (mdm_locations) একটা ডালকে নাম, ম্যানেজার আর দল দেওয়া।
 * - দুই লিড এক মানুষ: "এক নয়" বলে খারিজ করা জোড়া (NEXUS crm_duplicate_dismissals) — আবার দেখানো হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_territories')) {
            Schema::create('crm_territories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmtr_co_b_fk')->cascadeOnDelete();
                $table->string('name', 150);
                $table->foreignId('location_id')->constrained('mdm_locations', 'id', 'crmtr_loc_fk')->restrictOnDelete();
                $table->foreignId('manager_user_id')->nullable()->constrained('users', 'id', 'crmtr_mgr_fk')->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['company_id', 'location_id'], 'crmtr_loc_uq');
            });
        }

        if (! Schema::hasTable('crm_territory_members')) {
            Schema::create('crm_territory_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmtm_co_b_fk')->cascadeOnDelete();
                $table->foreignId('territory_id')->constrained('crm_territories', 'id', 'crmtm_tr_fk')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users', 'id', 'crmtm_us_fk')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['territory_id', 'user_id'], 'crmtm_uq');
            });
        }

        if (! Schema::hasTable('crm_duplicate_dismissals')) {
            Schema::create('crm_duplicate_dismissals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmdd_co_fk')->cascadeOnDelete();
                $table->foreignId('first_lead_id')->constrained('sal_leads', 'id', 'crmdd_a_fk')->cascadeOnDelete();
                $table->foreignId('second_lead_id')->constrained('sal_leads', 'id', 'crmdd_b_fk')->cascadeOnDelete();
                $table->foreignId('dismissed_by')->nullable()->constrained('users', 'id', 'crmdd_by_fk')->nullOnDelete();
                $table->timestamp('dismissed_at');

                $table->unique(['first_lead_id', 'second_lead_id'], 'crmdd_pair_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_duplicate_dismissals');
        Schema::dropIfExists('crm_territory_members');
        Schema::dropIfExists('crm_territories');
    }
};
