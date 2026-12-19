<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ⭐ CO (Mac run ba3, PublicIdTest, ১৯ ডিসেম্বর ২০২৬) — CRM-এর পনেরোটা টেবিলে বাইরের কী (`public_id`) ছিল না:
 *   চুক্তি/ডেস্ক/জরিপের সেটিং, SLA, ডেস্ক ও বণ্টনের সদস্য, ফলো-আপের ধাপ, সুযোগের প্রতিযোগী ও ভাগ, টিকিটের প্রাপ্যতা/ধাপ/বার্তা/পথ।
 * ⓘ ২১ ডিসেম্বরের মাইগ্রেশনের একই ছাঁচ: ঘর বসে, পুরনো সারি নিজের uuid পায়; নতুন সারি মডেলের HasPublicId থেকে।
 */
return new class extends Migration
{
    private const TABLES = [
        'crm_contract_settings', 'crm_contract_sla', 'crm_desk_members', 'crm_desk_settings', 'crm_followup_steps',
        'crm_lead_assignment_members', 'crm_opportunity_competitors', 'crm_opportunity_splits', 'crm_sla_policies',
        'crm_survey_settings', 'crm_surveys', 'crm_ticket_entitlements', 'crm_ticket_escalations', 'crm_ticket_messages',
        'crm_ticket_routes',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            if (! Schema::hasColumn($table, 'public_id')) {
                Schema::table($table, function (Blueprint $t): void {
                    $t->publicId();
                });
            }

            // ⛔ The fill stands outside the column's guard and takes only empty rows (migration safety, 20 Dec 2026): a run that stopped
            //    after the column came would otherwise leave old rows without a key for good - the next run skips a table that has it
            DB::table($table)->whereNull('public_id')->orderBy('id')->chunkById(500, function ($rows) use ($table): void {
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)->update(['public_id' => (string) Str::uuid7()]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'public_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $t): void {
                $t->dropUnique(['public_id']);
                $t->dropColumn('public_id');
            });
        }
    }
};
