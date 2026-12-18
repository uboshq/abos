<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ (Mac run fc20, PublicIdTest) — সার্ভিসের সব টেবিলে বাইরের কী (`public_id`): ঘর বসে, পুরনো সারি নিজের uuid পায়;
 *   নতুন সারি মডেলের HasPublicId থেকে। ⓘ abos-64-এর 2027_12_21_090000-এর একই ছাঁচ; যেখানে আগেই আছে, ছোঁয় না।
 */
return new class extends Migration
{
    private const TABLES = ['svc_blocked_devices', 'svc_bookings', 'svc_contract_items', 'svc_contract_visits', 'svc_contracts', 'svc_estimates', 'svc_field_visits', 'svc_job_cards', 'svc_job_events', 'svc_job_helpers', 'svc_job_quote_lines', 'svc_job_sublets', 'svc_job_trips', 'svc_loaner_issues', 'svc_loaners', 'svc_package_sales', 'svc_package_uses', 'svc_packages', 'svc_part_returns', 'svc_price_items', 'svc_quote_versions', 'svc_recalls', 'svc_technicians', 'svc_van_levels', 'svc_work_sessions', ];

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
        // ⓘ ফেরানো নয় — অনেক টেবিলে ঘরটা আগের মাইগ্রেশনের; কোনটা এটার বসানো, এখন আর জানা যায় না
    }
};
