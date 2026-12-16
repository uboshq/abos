<?php

declare(strict_types=1);

use App\Modules\MasterData\Support\PartyKinds;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ⭐ গ্রাহকের ধরন দুই দলে, আর নতুন তিনটা ধরন — মালিক, ১৬ ডিসেম্বর ২০২৬ ([[PartyKinds]])।
 *
 * - `segment` (b2c / b2b) — গ্রাহকের ধরনে; সরবরাহকারী আর "দুই দিকেই" ধরনে খালি।
 * - নতুন ধরন: প্রাতিষ্ঠানিক গ্রাহক, পাইকারি ক্রেতা, ব্যক্তি বিক্রেতা — প্রতিটা কোম্পানিতে, ⛔ বন্ধ অবস্থায়: পুরনো কোম্পানির মেনু
 *   আর ফর্ম যেমন ছিল তেমন থাকে, Super Admin চাইলে খোলেন।
 * - পর্দার নাম: ভোক্তা → সাধারণ গ্রাহক, সরবরাহকারী → সরাসরি সরবরাহকারী, সার্ভিস প্রোভাইডার → সেবাদাতা, Transport Vendor → Carrier —
 *   ⛔ কেবল যেখানে নামটা এখনো আগের ডিফল্ট; কোম্পানির নিজের দেওয়া নাম ছোঁয়া হয় না।
 *
 * ⛔ কোনো গ্রাহক, সরবরাহকারী, হিসাব বা লেনদেনে হাত নেই — কেবল ধরনের তালিকা।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mdm_party_types', function (Blueprint $table) {
            $table->string('segment', 3)->nullable()->after('applies_to');
        });

        foreach (PartyKinds::CUSTOMER as $code => [, , $segment]) {
            DB::table('mdm_party_types')->where('code', $code)->where('applies_to', 'customer')->update(['segment' => $segment]);
        }

        foreach (PartyKinds::OLD_NAMES as $code => [$oldEn, $oldBn]) {
            [$en, $bn] = PartyKinds::CUSTOMER[$code] ?? PartyKinds::SUPPLIER[$code];
            DB::table('mdm_party_types')->where('code', $code)->where('name_en', $oldEn)->update(['name_en' => $en]);
            DB::table('mdm_party_types')->where('code', $code)->where('name_bn', $oldBn)->update(['name_bn' => $bn]);
        }

        $now = now();
        // ⓘ যে কোম্পানিতে ধরনের তালিকাই বসেনি (খালি কোম্পানি), সেখানে নতুন কিছু নয় — তালিকা বসার দিন সব একসাথে আসে
        foreach (DB::table('mdm_party_types')->distinct()->pluck('company_id') as $companyId) {
            foreach (PartyKinds::ADDED as $code) {
                if (DB::table('mdm_party_types')->where('company_id', $companyId)->where('code', $code)->exists()) {
                    continue;
                }

                $customer = PartyKinds::CUSTOMER[$code] ?? null;
                [$en, $bn] = $customer ?? PartyKinds::SUPPLIER[$code];

                DB::table('mdm_party_types')->insert([
                    'public_id' => (string) Str::uuid7(),
                    'company_id' => $companyId,
                    'code' => $code,
                    'name_en' => $en,
                    'name_bn' => $bn,
                    'applies_to' => $customer !== null ? 'customer' : 'supplier',
                    'segment' => $customer[2] ?? null,
                    'is_default' => false,
                    'is_active' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /** ফেরত — কেবল নতুন ধরনের যে সারিগুলো কেউ ব্যবহার করেননি; নাম ফেরে আগের ডিফল্টে */
    public function down(): void
    {
        foreach (DB::table('mdm_party_types')->whereIn('code', PartyKinds::ADDED)->get(['id']) as $row) {
            $used = DB::table('customers')->where('party_type_id', $row->id)->exists()
                || DB::table('suppliers')->where('party_type_id', $row->id)->exists();
            if (! $used) {
                DB::table('mdm_party_types')->where('id', $row->id)->delete();
            }
        }

        foreach (PartyKinds::OLD_NAMES as $code => [$oldEn, $oldBn]) {
            [$en, $bn] = PartyKinds::CUSTOMER[$code] ?? PartyKinds::SUPPLIER[$code];
            DB::table('mdm_party_types')->where('code', $code)->where('name_en', $en)->update(['name_en' => $oldEn]);
            DB::table('mdm_party_types')->where('code', $code)->where('name_bn', $bn)->update(['name_bn' => $oldBn]);
        }

        Schema::table('mdm_party_types', function (Blueprint $table) {
            $table->dropColumn('segment');
        });
    }
};
