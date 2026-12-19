<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Beauty plan row 74 (19 Dec 2026): a time still free a few hours ahead is offered online at a lower price. The percent
 * given stays on the booking (the lines already carry the lower price), so the desk and the reports see why it was cheaper.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bw_appointments') && ! Schema::hasColumn('bw_appointments', 'last_minute_percent')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->decimal('last_minute_percent', 5, 2)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_appointments', 'last_minute_percent')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->dropColumn('last_minute_percent');
            });
        }
    }
};
