<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM দ্বিতীয় ফাঁক ৬ (২০ ডিসেম্বর ২০২৬): নিজের রিপোর্ট বানানো (SF Report Builder, HubSpot custom reports, Zoho Analytics) —
 * কোন জিনিস (ডিল/লিড/অভিযোগ), কোন কলাম, কোন ছাঁকনি, কী ধরে ভাগ, গুনতি না যোগফল; রাখা যায়, সবার সাথে ভাগ করা যায় ([[ReportBuilder]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_saved_reports')) {
            Schema::create('crm_saved_reports', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmrp_co_fk')->cascadeOnDelete();
                $table->foreignId('owner_user_id')->constrained('users', 'id', 'crmrp_us_fk')->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('object', 20);
                $table->json('settings');
                $table->boolean('is_shared')->default(false);
                $table->timestamps();

                $table->index(['company_id', 'owner_user_id'], 'crmrp_ow_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_saved_reports');
    }
};
