<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৫ (১৮ ডিসেম্বর ২০২৬) — এই ধাপে SLA-র কোন খবর গেছে: ০ কিছু না, ১ আগাম, ২ পেরিয়েছে, ৩ ওপরে।
 * ⛔ আগে বোর্ডে কেবল লাল হত; কেউ না তাকালে দেরির কথা কেউ জানত না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'sla_alert')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->unsignedTinyInteger('sla_alert')->default(0);
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn('sla_alert');
        });
    }
};
