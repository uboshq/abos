<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Beauty plan row 18 (19 Dec 2026): a professional subscribes her own phone calendar (Google, Apple, Outlook) to a secret
 * read-only link of her bookings. Only the sha256 of the link's random token is kept; a new link or "remove" ends the old one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_professionals')) {
            return;
        }
        if (! Schema::hasColumn('bw_professionals', 'calendar_token_hash')) {
            Schema::table('bw_professionals', function (Blueprint $t): void {
                $t->string('calendar_token_hash', 64)->nullable();
            });
        }
        if (! Schema::hasIndex('bw_professionals', 'bwpro_cal_token_uq')) {
            Schema::table('bw_professionals', function (Blueprint $t): void {
                $t->unique('calendar_token_hash', 'bwpro_cal_token_uq');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_professionals', 'calendar_token_hash')) {
            Schema::table('bw_professionals', function (Blueprint $t): void {
                $t->dropUnique('bwpro_cal_token_uq');
                $t->dropColumn('calendar_token_hash');
            });
        }
    }
};
