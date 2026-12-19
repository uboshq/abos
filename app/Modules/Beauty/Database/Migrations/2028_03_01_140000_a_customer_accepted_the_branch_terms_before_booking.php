<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Beauty plan row 34 (19 Dec 2026): the booking page shows the branch's cancel window (and the deposit, when one is
 * asked) and the customer ticks that they accept it before the time is held. The moment of that tick stays on the
 * booking, so the desk can show it when a late cancel or a kept deposit is argued.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bw_appointments') && ! Schema::hasColumn('bw_appointments', 'policy_accepted_at')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->timestamp('policy_accepted_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_appointments', 'policy_accepted_at')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->dropColumn('policy_accepted_at');
            });
        }
    }
};
