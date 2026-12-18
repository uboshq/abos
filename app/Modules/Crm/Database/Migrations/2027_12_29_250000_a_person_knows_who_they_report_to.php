<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৮ — কে কার অধীনে, কতটা প্রভাব, কোন পক্ষে ([[Contacts]]; Salesforce-এর Reports To আর
 * HubSpot/Dynamics-এর org chart ও buying-role map-এর মতো)। গ্রাহকের পাতায় গাছের মতো দেখায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('crm_contacts') && ! Schema::hasColumn('crm_contacts', 'reports_to_id')) {
            Schema::table('crm_contacts', function (Blueprint $table): void {
                $table->foreignId('reports_to_id')->nullable()->after('job_title')->constrained('crm_contacts', 'id', 'crmct_boss_fk')->nullOnDelete();
                $table->string('influence', 10)->nullable()->after('reports_to_id');
                $table->string('attitude', 10)->nullable()->after('influence');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('crm_contacts', 'reports_to_id')) {
            Schema::table('crm_contacts', function (Blueprint $table): void {
                $table->dropForeign('crmct_boss_fk');
                $table->dropColumn(['reports_to_id', 'influence', 'attitude']);
            });
        }
    }
};
