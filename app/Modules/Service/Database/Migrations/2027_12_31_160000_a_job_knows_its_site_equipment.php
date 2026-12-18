<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২৪৩ — কাজ জানে কোন বসানো যন্ত্রের (Salesforce FSM-এর "work order on asset"): যন্ত্রের খাতা থেকে কাজ খোলা,
 *   যন্ত্রের সারিতে তার কাজের সংখ্যা আর শেষ কাজ — যন্ত্রের সার্ভিসের ইতিহাস।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'equipment_id')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->foreignId('equipment_id')->nullable()->constrained('svc_equipment')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t) {
            $t->dropConstrainedForeignId('equipment_id');
        });
    }
};
