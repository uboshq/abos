<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ২৯৩ — যন্ত্রের ম্যানুয়াল/নকশার লিংক: মাঠে টেকনিশিয়ান যন্ত্রের পাতা থেকেই খোলে। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_equipment', 'manual_url')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->string('manual_url', 300)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropColumn('manual_url');
        });
    }
};
