<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৫২ (১৯ ডিসেম্বর ২০২৬) — আটকে থাকার কারণ কবে থেকে ([[JobWorkflow::hold()]], [[ServiceReports::held()]])।
 *   ⛔ আগে কেবল কারণ লেখা থাকত — কোন কাজ কত দিন আটকে, রিপোর্টে বলা যেত না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'hold_since')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->timestamp('hold_since')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'hold_since')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn('hold_since');
        });
    }
};
