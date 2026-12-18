<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * নিজের ধরনের রেকর্ড (CRM ফাঁক-তালিকা: custom objects; Salesforce custom object / HubSpot custom object-এর মতো)।
 *
 *  - crm_custom_objects: কোম্পানির বানানো ধরন — নাম, কোড, কার সাথে জোড়া (কারো না / গ্রাহক / লিড)।
 *  - crm_custom_records: সেই ধরনের সারি — শাখার, শিরোনাম, জোড়া গ্রাহক বা লিড, কার দায়িত্বে।
 *  - ঘরগুলো নতুন টেবিলে নয়: ABOS-এর নিজস্ব ঘরের ইঞ্জিনে (custom_fields, entity = 'crm_obj_{id}') — এক ইঞ্জিন।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_custom_objects')) {
            Schema::create('crm_custom_objects', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmco_co_fk')->cascadeOnDelete();
                $table->string('code', 40);
                $table->string('name_en', 120);
                $table->string('name_bn', 120)->nullable();
                $table->string('links_to', 16)->default('none');
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmco_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->unique(['company_id', 'code'], 'crmco_code_uq');
            });
        }

        if (! Schema::hasTable('crm_custom_records')) {
            Schema::create('crm_custom_records', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmcr_co_b_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmcr_br_fk')->restrictOnDelete();
                $table->foreignId('object_id')->constrained('crm_custom_objects', 'id', 'crmcr_obj_fk')->cascadeOnDelete();
                $table->string('title', 191);
                $table->foreignId('customer_id')->nullable()->constrained('customers', 'id', 'crmcr_cus_fk')->nullOnDelete();
                $table->foreignId('lead_id')->nullable()->constrained('sal_leads', 'id', 'crmcr_lead_fk')->nullOnDelete();
                $table->foreignId('owner_user_id')->nullable()->constrained('users', 'id', 'crmcr_own_b_fk')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmcr_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->index(['company_id', 'object_id', 'branch_id'], 'crmcr_list_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_custom_records');
        Schema::dropIfExists('crm_custom_objects');
    }
};
