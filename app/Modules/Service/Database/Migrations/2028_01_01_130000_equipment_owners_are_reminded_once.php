<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ২৭৩ — যন্ত্রের মালিককে সার্ভিসের দিনের আগে SMS, প্রতিটা বাকির দিনের জন্য একবার (কোন দিনের জন্য জানানো হলো)। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_equipment', 'reminded_for')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->date('reminded_for')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropColumn('reminded_for');
        });
    }
};
