<?php

declare(strict_types=1);

use App\Core\Platform\BusinessKinds;
use App\Modules\MasterData\Support\PartyKinds;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ Every company shows the customer kinds the owner's plan gives its family (owner, 20 Dec 2026: "B2B কাস্টমারে হোলসেলার আর
 *   রিটেলার আছে … রিসেলার নাই, প্রতিষ্ঠান নাই — প্ল্যান অনুযায়ী করবা"). Old companies got Corporate and Reseller switched off
 *   when those kinds were added; a shop now has B2C + the four B2B, a depot also its channel partners ([[PartyKinds::ON_BY_FAMILY]]).
 * ⛔ Only switches kinds ON; never switches one off, never touches a customer, a name or a default.
 *   Family: the company's business kind(s) if set, else the edition (Managio = shop, ABOS/Adi = depot).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mdm_party_types') || ! Schema::hasTable('companies')) {
            return;
        }

        $hasKinds = Schema::hasColumn('companies', 'business_kinds');
        $hasType = Schema::hasColumn('companies', 'business_type');
        $edition = config('abos.edition') === 'managio' ? 'shop' : 'depot';

        foreach (DB::table('companies')->get() as $company) {
            $kinds = [];
            if ($hasKinds && is_string($company->business_kinds ?? null)) {
                $kinds = array_values(array_filter((array) json_decode($company->business_kinds, true), 'is_string'));
            }
            if ($kinds === [] && $hasType && is_string($company->business_type ?? null) && $company->business_type !== '') {
                $kinds = [$company->business_type];
            }
            $family = $kinds === [] ? null : BusinessKinds::familyOf($kinds);
            $family = in_array($family, ['shop', 'depot'], true) ? $family : $edition;

            DB::table('mdm_party_types')
                ->where('company_id', $company->id)
                ->whereIn('code', PartyKinds::ON_BY_FAMILY[$family])
                ->where('is_active', false)
                ->update(['is_active' => true, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // ⓘ Nothing to undo safely: we cannot tell a kind this switched on from one a company switched on itself.
    }
};
