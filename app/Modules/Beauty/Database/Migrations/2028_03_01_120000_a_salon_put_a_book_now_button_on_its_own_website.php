<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Beauty digital D6 (19 Dec 2026): "Book Now" on Facebook / Instagram / Google and a widget on the salon's own website.
 * bw_appointments.web_source: where an online booking came from (facebook, instagram, google, whatsapp, qr, widget, site).
 * The widget opens the brand's own pages in a window of their own (not a frame: the session cookie is SameSite=Lax, a
 * cross-site frame would lose it), so no site list is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bw_appointments') && ! Schema::hasColumn('bw_appointments', 'web_source')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->string('web_source', 12)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_appointments', 'web_source')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->dropColumn('web_source');
            });
        }
    }
};
