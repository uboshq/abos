<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ A company may have several business kinds (owner, 20 Dec 2026: a mobile shop that is also a gadget shop) - [[Company::businessKinds()]].
 *
 * - `companies.business_kinds` (JSON list); `business_type` stays and keeps the first kind, so older readers still work.
 * - A company that already has a kind gets it as a list of one. ⛔ No other column, no setting, no switch is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('companies') || ! Schema::hasColumn('companies', 'business_type')) {
            return;
        }

        if (! Schema::hasColumn('companies', 'business_kinds')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->json('business_kinds')->nullable();
            });
        }

        foreach (DB::table('companies')->whereNotNull('business_type')->where('business_type', '!=', '')->whereNull('business_kinds')
            ->get(['id', 'business_type']) as $row) {
            DB::table('companies')->where('id', $row->id)->update(['business_kinds' => json_encode([(string) $row->business_type])]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('companies') && Schema::hasColumn('companies', 'business_kinds')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->dropColumn('business_kinds');
            });
        }
    }
};
