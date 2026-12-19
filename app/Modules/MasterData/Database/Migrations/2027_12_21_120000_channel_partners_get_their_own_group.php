<?php

declare(strict_types=1);

use App\Modules\MasterData\Support\PartyKinds;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ⭐ Channel partners get their own group (owner, 20 Dec 2026 - [[PartyKinds]]).
 *
 * - Distributor (DISTRIB, code kept: Adi's real customers use it) moves from B2B to the channel group ('chn').
 * - New screen names (Reseller, Wholesaler, Retailer, Distributor in Bangla) - ⛔ only where the name is still the old default;
 *   a name a company gave itself is never touched.
 * - Six new channel kinds (Stockist, Sub-distributor, Sub-stockist, Sub-dealer, Micro Distributor, Franchisee) in every company
 *   that already has its kinds list - ⛔ switched off: an old company's menu and form stay as they were, Super Admin opens them.
 * - A new supplier kind, Manufacturer (MANUF), the same way - switched off.
 *
 * ⛔ No customer, supplier, account or transaction is touched - only the kinds list.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mdm_party_types') || ! Schema::hasColumn('mdm_party_types', 'segment')) {
            return;
        }

        DB::table('mdm_party_types')->where('code', 'DISTRIB')->where('applies_to', 'customer')->update(['segment' => PartyKinds::CHANNEL]);

        foreach (PartyKinds::RENAMED_20_DEC as $code => [$oldEn, $oldBn]) {
            [$en, $bn] = PartyKinds::CUSTOMER[$code];
            DB::table('mdm_party_types')->where('code', $code)->where('name_en', $oldEn)->update(['name_en' => $en]);
            DB::table('mdm_party_types')->where('code', $code)->where('name_bn', $oldBn)->update(['name_bn' => $bn]);
        }

        $now = now();
        // a company with no kinds list yet gets nothing here - the whole list arrives together the day it is seeded
        foreach (DB::table('mdm_party_types')->distinct()->pluck('company_id') as $companyId) {
            foreach ([...PartyKinds::ADDED_CHANNEL, ...PartyKinds::ADDED_SUPPLIER] as $code) {
                // ⓘ the unique key (company_id, code) counts soft-deleted rows too - the query builder sees them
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

    /** back - only the added rows nobody used; names return to the old default where they still carry the new one */
    public function down(): void
    {
        if (! Schema::hasTable('mdm_party_types') || ! Schema::hasColumn('mdm_party_types', 'segment')) {
            return;
        }

        foreach (DB::table('mdm_party_types')->whereIn('code', [...PartyKinds::ADDED_CHANNEL, ...PartyKinds::ADDED_SUPPLIER])->get(['id']) as $row) {
            $used = DB::table('customers')->where('party_type_id', $row->id)->exists()
                || DB::table('suppliers')->where('party_type_id', $row->id)->exists();
            if (! $used) {
                DB::table('mdm_party_types')->where('id', $row->id)->delete();
            }
        }

        foreach (PartyKinds::RENAMED_20_DEC as $code => [$oldEn, $oldBn]) {
            [$en, $bn] = PartyKinds::CUSTOMER[$code];
            DB::table('mdm_party_types')->where('code', $code)->where('name_en', $en)->update(['name_en' => $oldEn]);
            DB::table('mdm_party_types')->where('code', $code)->where('name_bn', $bn)->update(['name_bn' => $oldBn]);
        }

        DB::table('mdm_party_types')->where('code', 'DISTRIB')->where('applies_to', 'customer')->update(['segment' => PartyKinds::B2B]);
    }
};
