<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১১ — এক গ্রাহক বা লিডের অনেক মানুষ, আর সুযোগে তাঁদের ভূমিকা
 * (SF Contacts + Opportunity Contact Roles, HubSpot association labels, Dynamics stakeholders)।
 *
 * ⓘ আগে গ্রাহক বা লিডে কেবল একটা `contact_person` ঘর — ক্রয় কর্মকর্তা, হিসাবের মানুষ, মালিক একসাথে লেখা যেত না।
 * ⓘ মানুষটি গ্রাহকের বা লিডের (একটা)। লিড গ্রাহক হলে তার মানুষেরা গ্রাহকের পাতাতেও আসেন — সারি সরাতে হয় না।
 * ⛔ গ্রাহক শাখা ধরে আলাদা — মানুষও সেই শাখার গ্রাহকেরই, এক শাখার মানুষ আরেক শাখায় যান না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_contacts')) {
            Schema::create('crm_contacts', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->cascadeOnDelete();
                $table->foreignId('lead_id')->nullable()->constrained('sal_leads')->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('job_title', 120)->nullable();
                $table->string('phone', 32)->nullable();
                $table->string('email', 191)->nullable();
                $table->boolean('is_primary')->default(false);
                $table->string('notes', 1000)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'customer_id']);
                $table->index(['company_id', 'lead_id']);
                $table->index(['company_id', 'phone']);
            });
        }

        if (! Schema::hasTable('crm_deal_contacts')) {
            Schema::create('crm_deal_contacts', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('opportunity_id')->constrained('sal_opportunities')->cascadeOnDelete();
                $table->foreignId('contact_id')->constrained('crm_contacts')->cascadeOnDelete();
                $table->string('role', 32);
                $table->boolean('is_primary')->default(false);
                $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['opportunity_id', 'contact_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_deal_contacts');
        Schema::dropIfExists('crm_contacts');
    }
};
