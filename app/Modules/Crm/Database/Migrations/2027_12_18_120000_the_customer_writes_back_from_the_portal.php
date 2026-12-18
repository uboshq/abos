<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM C7 — গ্রাহক পোর্টাল থেকে নিজের অভিযোগে লেখেন (১৮ ডিসেম্বর ২০২৬)।
 *
 * ⓘ গ্রাহকের বার্তা আলাদা চিহ্নে — কর্মীর উত্তর নয়, তাই "প্রথম উত্তর"-এর ঘড়ি থামায় না ([[TicketDesk::customerSays()]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('crm_ticket_messages', 'from_customer')) {
            Schema::table('crm_ticket_messages', function (Blueprint $table) {
                $table->boolean('from_customer')->default(false)->after('is_internal');
            });
        }
    }

    public function down(): void
    {
        Schema::table('crm_ticket_messages', function (Blueprint $table) {
            $table->dropColumn('from_customer');
        });
    }
};
