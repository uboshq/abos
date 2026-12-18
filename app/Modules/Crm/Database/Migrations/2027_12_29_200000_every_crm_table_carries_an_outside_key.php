<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ (CO-র মাইগ্রেশন-রিভিউ ৪) — CRM-এর যে ৩৬টা টেবিল বাইরের কী (`public_id`) ছাড়া তৈরি হয়েছিল, সেগুলোতে ঘর বসে,
 *   পুরনো সারি নিজের uuid পায়; নতুন সারি মডেলের HasPublicId থেকে। ⓘ সার্ভিসের 2027_12_29_100000-এর একই ছাঁচ; যেখানে আগেই আছে, ছোঁয় না।
 */
return new class extends Migration
{
    private const TABLES = [
        'crm_account_parents',
        'crm_attributions',
        'crm_booking_pages',
        'crm_bookings',
        'crm_calendar_events',
        'crm_calendar_feeds',
        'crm_calendar_links',
        'crm_campaign_clicks',
        'crm_campaign_sends',
        'crm_canned_replies',
        'crm_contract_terms',
        'crm_conversation_messages',
        'crm_custom_objects',
        'crm_custom_records',
        'crm_data_requests',
        'crm_deal_credits',
        'crm_duplicate_dismissals',
        'crm_event_registrations',
        'crm_events',
        'crm_forecast_calls',
        'crm_forecast_categories',
        'crm_forecast_finals',
        'crm_forecast_snapshot_lines',
        'crm_landing_pages',
        'crm_lead_chances',
        'crm_lead_models',
        'crm_quote_links',
        'crm_segment_members',
        'crm_segments',
        'crm_social_posts',
        'crm_territories',
        'crm_territory_members',
        'crm_ticket_returns',
        'crm_web_form_entries',
        'crm_workflow_runs',
        'crm_workflows',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'public_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $t): void {
                $t->publicId();
            });

            DB::table($table)->orderBy('id')->chunkById(500, function ($rows) use ($table): void {
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)->update(['public_id' => (string) Str::uuid7()]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'public_id')) {
                Schema::table($table, function (Blueprint $t): void {
                    $t->dropUnique(['public_id']);
                    $t->dropColumn('public_id');
                });
            }
        }
    }
};
