<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * দক্ষতা ধরে টিকিট বণ্টন (CRM ফাঁক-তালিকা; Zendesk/Salesforce Omni-র skills routing-এর মতো)।
 *
 *  - crm_desk_members.skills: সদস্য কোন কোন ধরনের টিকিট ধরেন — টিকিটের "ধরন" (category)-এর নামই, ছোট হাতে।
 *  - crm_desk_settings.skill_wait_minutes: দক্ষ সবার হাত ভরা থাকলে টিকিট কত মিনিট তাঁদের অপেক্ষা করবে,
 *    তারপর যার জায়গা আছে তাঁর কাছে। ০ = অপেক্ষা নয়, সাথে সাথে অন্য কেউ।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('crm_desk_members', 'skills')) {
            Schema::table('crm_desk_members', function (Blueprint $table) {
                $table->json('skills')->nullable()->after('capacity');
            });
        }

        if (! Schema::hasColumn('crm_desk_settings', 'skill_wait_minutes')) {
            Schema::table('crm_desk_settings', function (Blueprint $table) {
                $table->unsignedSmallInteger('skill_wait_minutes')->default(30)->after('supervisor_user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('crm_desk_settings', function (Blueprint $table) {
            $table->dropColumn('skill_wait_minutes');
        });

        Schema::table('crm_desk_members', function (Blueprint $table) {
            $table->dropColumn('skills');
        });
    }
};
