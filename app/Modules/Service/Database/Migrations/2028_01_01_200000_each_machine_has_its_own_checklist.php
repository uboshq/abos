<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ৩১০ — যন্ত্রের নিজের চেকলিস্ট (প্রতি লাইনে একটা), ভিজিট শেষের চেকলিস্টে কোম্পানির তালিকার পরে। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_equipment', 'checklist')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->text('checklist')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropColumn('checklist');
        });
    }
};
