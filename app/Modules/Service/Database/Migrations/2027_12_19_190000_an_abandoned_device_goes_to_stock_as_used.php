<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৯ — পরিত্যক্ত যন্ত্র পুরনো মাল হিসেবে মজুদে ([[AbandonedToStock]]): কবে, কোন পিস, কত খরচে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'stocked_at')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->timestamp('stocked_at')->nullable()->after('abandoned_at');
            $table->foreignId('stocked_serial_id')->nullable()->after('stocked_at')
                ->constrained('inv_serial_numbers', 'id', 'svc_job_cards_stocked_serial_fk')->restrictOnDelete();
            $table->decimal('stocked_cost', 18, 4)->nullable()->after('stocked_serial_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'stocked_at')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropForeign('svc_job_cards_stocked_serial_fk');
            $table->dropColumn(['stocked_at', 'stocked_serial_id', 'stocked_cost']);
        });
    }
};
