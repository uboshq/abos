<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ দরপত্রে কার দর নেওয়া হলো — কে, কবে, আর সবচেয়ে কমটা না নিলে কেন ([[RfqService::award()]], ৩০ ডিসেম্বর ২০২৬)। ⓘ পুরনো সারি খালিই থাকে: আন্দাজে নাম বসে না। */
return new class extends Migration
{
    private const LINKS = [['pur_rfqs', 'awarded_quotation_id', 'pur_quotations']];

    public function up(): void
    {
        if (! Schema::hasColumn('pur_rfqs', 'awarded_quotation_id')) {
            Schema::table('pur_rfqs', function (Blueprint $table) {
                $table->unsignedBigInteger('awarded_quotation_id')->nullable()->after('status');
                $table->unsignedBigInteger('awarded_by')->nullable()->after('awarded_quotation_id');
                $table->timestamp('awarded_at')->nullable()->after('awarded_by');
                $table->string('award_reason', 500)->nullable()->after('awarded_at');
            });
        }

        SafeForeignKeys::add(self::LINKS);
    }

    public function down(): void
    {
        SafeForeignKeys::drop(self::LINKS);

        Schema::table('pur_rfqs', fn (Blueprint $table) => $table->dropColumn(['awarded_quotation_id', 'awarded_by', 'awarded_at', 'award_reason']));
    }
};
