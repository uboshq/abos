<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৭ — বণ্টনে ছুটি আর সীমা ([[LeadAssignment]])।
 * ⓘ crm_lead_assignment_members.max_open — একজনের হাতে একসাথে কয়টা খোলা লিড; খালি = সীমা নেই (আগের মতো)। ->after() নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('crm_lead_assignment_members') && ! Schema::hasColumn('crm_lead_assignment_members', 'max_open')) {
            Schema::table('crm_lead_assignment_members', function (Blueprint $table) {
                $table->unsignedSmallInteger('max_open')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('crm_lead_assignment_members', 'max_open')) {
            Schema::table('crm_lead_assignment_members', fn (Blueprint $table) => $table->dropColumn('max_open'));
        }
    }
};
