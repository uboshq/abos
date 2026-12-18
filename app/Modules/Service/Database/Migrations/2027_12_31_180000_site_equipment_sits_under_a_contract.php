<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ২৫১ — বসানো যন্ত্র কোন সেবা চুক্তিতে (Salesforce FSM-এর "asset under service contract"): চুক্তি চালু থাকলে "চুক্তিতে" চিহ্ন। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_equipment', 'contract_id')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->foreignId('contract_id')->nullable()->constrained('svc_contracts')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropConstrainedForeignId('contract_id');
        });
    }
};
