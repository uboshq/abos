<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ২৯৮ — ওয়ারেন্টি শেষের আগে মালিককে একবার SMS: কোন ওয়ারেন্টি-শেষের দিনের জন্য জানানো হলো। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_equipment', 'warranty_told_for')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->date('warranty_told_for')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropColumn('warranty_told_for');
        });
    }
};
