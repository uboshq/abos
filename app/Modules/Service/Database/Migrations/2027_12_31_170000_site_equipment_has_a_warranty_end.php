<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ২৫০ — বসানো যন্ত্রের ওয়ারেন্টি শেষের দিন: খাতায় আর যন্ত্রের কাজে "ওয়ারেন্টিতে আছে" চিহ্ন। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_equipment', 'warranty_until')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->date('warranty_until')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropColumn('warranty_until');
        });
    }
};
