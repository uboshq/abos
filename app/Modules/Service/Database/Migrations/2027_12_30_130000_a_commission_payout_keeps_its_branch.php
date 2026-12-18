<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⓘ abos-64 (২০৮) — কমিশন কোন শাখার টাকায় গেল: দেওয়ার সময়ের টেকনিশিয়ানের শাখা (পরে বদলালেও ভাউচার ঠিক শাখায়)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_commission_payouts', 'branch_id')) {
            Schema::table('svc_commission_payouts', fn (Blueprint $t) => $t->unsignedBigInteger('branch_id')->nullable()->index());
            DB::table('svc_commission_payouts')->whereNull('branch_id')->update([
                'branch_id' => DB::raw('(SELECT branch_id FROM svc_technicians WHERE svc_technicians.id = svc_commission_payouts.technician_id)'),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_commission_payouts', 'branch_id')) {
            Schema::table('svc_commission_payouts', fn (Blueprint $t) => $t->dropColumn('branch_id'));
        }
    }
};
