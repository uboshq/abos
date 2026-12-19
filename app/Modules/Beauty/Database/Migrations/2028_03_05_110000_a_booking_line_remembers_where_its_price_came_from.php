<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বুকিংয়ের লাইনের দাম কোথা থেকে — 'list' (দামের তালিকা), 'tier' (কর্মীর স্তর), 'manual' (দুটোর কোনোটাই নয়); পুরনো লাইনে null।
 *   বিলে কেবল ইঞ্জিনের দাম (list/tier) বিক্রির দাম-নিয়মের মাফ পায় ([[\App\Core\Services\PricedLines]]); null বা manual আগের মতো আটকায়
 *   (Abos CO, 19 Dec 2026)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bw_appointment_lines') && ! Schema::hasColumn('bw_appointment_lines', 'price_source')) {
            Schema::table('bw_appointment_lines', function (Blueprint $t): void {
                $t->string('price_source', 10)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bw_appointment_lines') && Schema::hasColumn('bw_appointment_lines', 'price_source')) {
            Schema::table('bw_appointment_lines', function (Blueprint $t): void {
                $t->dropColumn('price_source');
            });
        }
    }
};
