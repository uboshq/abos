<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৩ (১৯ ডিসেম্বর ২০২৬) — চুক্তির নবায়ন (Zoho / SAP FSM "contract renewal"): শেষের আগে একবার SMS,
 *   আর নবায়নে নতুন খসড়া চুক্তি — কোনটা থেকে নবায়ন তা জোড়া। ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_contracts)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_contracts', 'renewal_reminded_at')) {
            return;
        }
        Schema::table('svc_contracts', function (Blueprint $table) {
            $table->timestamp('renewal_reminded_at')->nullable();
            $table->unsignedBigInteger('renewed_by_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_contracts', 'renewal_reminded_at')) {
            return;
        }
        Schema::table('svc_contracts', function (Blueprint $table) {
            $table->dropIndex(['renewed_by_id']);
            $table->dropColumn(['renewal_reminded_at', 'renewed_by_id']);
        });
    }
};
