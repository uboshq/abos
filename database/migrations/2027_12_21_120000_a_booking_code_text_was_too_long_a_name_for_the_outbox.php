<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * sms_outbox.source was 16 long; the modules queue under longer names - 'beauty_booking_code' (19), 'beauty_portal_code',
 * 'beauty_class_code', 'commerce_subscription' (21), 'commerce_trade_ask', 'commerce_question'. MySQL refused the insert
 * ("Data too long for column 'source'"), so on the demo (19 Dec 2026) every online booking died with a 500 at the phone
 * code - the guest never got the text. Widened to 40; [[EverySmsSourceFitsTheOutboxTest]] keeps every name under it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sms_outbox') && Schema::hasColumn('sms_outbox', 'source')) {
            Schema::table('sms_outbox', function (Blueprint $table): void {
                $table->string('source', 40)->change();
            });
        }
    }

    public function down(): void
    {
        // never narrowed again: rows written under the longer names would not fit
    }
};
