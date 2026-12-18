<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — ওয়াক-ইনের সেবাতেও মাল খরচ (abos-64; CO ১৯ ডিসেম্বর): টোকেনের রঙেও টিউব খালি হয়, মজুদ জানত না।
 * ⓘ bw_backbar_uses-এ বুকিং ঐচ্ছিক, টোকেন আর টোকেনের ক্রম (seq) — একই টোকেন-সেবা-মালে একবারই (bwbu_ticket_once)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bw_backbar_uses', function (Blueprint $t): void {
            $t->unsignedBigInteger('appointment_id')->nullable()->change();
            $t->unsignedBigInteger('appointment_line_id')->nullable()->change();
            if (! Schema::hasColumn('bw_backbar_uses', 'queue_ticket_id')) {
                $t->foreignId('queue_ticket_id')->nullable()->constrained('bw_queue_tickets', 'id', 'bwbu_ticket_fk')->cascadeOnDelete();
                $t->unsignedSmallInteger('ticket_seq')->nullable();
                $t->unique(['queue_ticket_id', 'ticket_seq', 'product_id'], 'bwbu_ticket_once');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bw_backbar_uses', function (Blueprint $t): void {
            if (Schema::hasColumn('bw_backbar_uses', 'queue_ticket_id')) {
                $t->dropUnique('bwbu_ticket_once');
                $t->dropForeign('bwbu_ticket_fk');
                $t->dropColumn(['queue_ticket_id', 'ticket_seq']);
            }
        });
    }
};
