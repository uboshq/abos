<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ২৭৭ — যন্ত্র কোন এলাকায় (রুট/জোন), এলাকা ধরে তালিকা ছেঁকে একদিনে এক এলাকার কাজ সাজানো যায়। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_equipment', 'area')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->string('area', 80)->nullable()->index('svceq_area_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropIndex('svceq_area_idx');
            $t->dropColumn('area');
        });
    }
};
