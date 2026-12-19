<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Beauty plan row 51 (19 Dec 2026): a branch prices its quiet hours lower online, every week - by weekday and hour, a
 * percent off (bw_branch_profiles.off_peak, a short list of rules). A booking keeps which online offer it was given
 * (bw_appointments.offer_kind: last_minute | off_peak) beside the percent (last_minute_percent, the offer's percent).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bw_branch_profiles') && ! Schema::hasColumn('bw_branch_profiles', 'off_peak')) {
            Schema::table('bw_branch_profiles', function (Blueprint $t): void {
                $t->json('off_peak')->nullable();
            });
        }

        if (Schema::hasTable('bw_appointments') && ! Schema::hasColumn('bw_appointments', 'offer_kind')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->string('offer_kind', 12)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_appointments', 'offer_kind')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->dropColumn('offer_kind');
            });
        }

        if (Schema::hasColumn('bw_branch_profiles', 'off_peak')) {
            Schema::table('bw_branch_profiles', function (Blueprint $t): void {
                $t->dropColumn('off_peak');
            });
        }
    }
};
