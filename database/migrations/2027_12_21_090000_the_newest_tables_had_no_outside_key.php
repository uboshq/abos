<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ⭐ abos-64 (Mac run fc20, PublicIdTest) — ডিসেম্বরের নতুন টেবিলগুলোয় বাইরের কী (`public_id`) ছিল না: কমার্স, POS-এর EFD/উপহার কার্ড,
 *   প্রচারের স্তর/স্ট্যাম্প, রেস্টুরেন্ট, বিলের সঙ্গী সারি (ডাক্তার, প্রেসক্রিপশন, রিফিল), সার্ভিসের চুক্তি/ঘটনা/কোটেশন/লোনার।
 * ⓘ ৫ আগস্ট ২০২৬-এর মাইগ্রেশনের একই ছাঁচ: ঘর বসে, পুরনো সারি নিজের uuid পায়; নতুন সারি মডেলের HasPublicId থেকে।
 */
return new class extends Migration
{
    private const TABLES = [
        'commerce_storefront_domains', 'commerce_storefront_products', 'commerce_storefront_warehouses',
        'pos_efd_devices', 'pos_efd_sends', 'pos_gift_card_moves',
        'promotion_customer_tiers', 'promotion_member_tiers', 'promotion_stamps',
        'rest_bookings', 'rest_equipment', 'rest_guest_profiles', 'rest_hygiene_checks', 'rest_menu_card_items', 'rest_menu_cards',
        'rest_online_channels', 'rest_order_lines', 'rest_tables', 'rest_wastage',
        'sal_doctors', 'sal_invoice_billed_for', 'sal_invoice_extras', 'sal_invoice_rx', 'sal_refill_reminders',
        'svc_contract_items', 'svc_contract_visits', 'svc_job_events', 'svc_job_quote_lines', 'svc_loaner_issues',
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
