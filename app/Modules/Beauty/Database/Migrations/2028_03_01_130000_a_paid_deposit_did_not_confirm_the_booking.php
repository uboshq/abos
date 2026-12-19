<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Beauty digital review fix (Tab4, 19 Dec 2026): a web deposit was paid but the booking did not move to confirmed
 * (the hold had lapsed, or the flow refused). The reason stays on the paid try so the desk sees it, and the next
 * return or IPN of the same try asks again ([[\App\Modules\Beauty\Services\Digital\PayLinks::complete()]]).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bw_web_payments') && ! Schema::hasColumn('bw_web_payments', 'confirm_failed_reason')) {
            Schema::table('bw_web_payments', function (Blueprint $t): void {
                $t->string('confirm_failed_reason', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_web_payments', 'confirm_failed_reason')) {
            Schema::table('bw_web_payments', function (Blueprint $t): void {
                $t->dropColumn('confirm_failed_reason');
            });
        }
    }
};
