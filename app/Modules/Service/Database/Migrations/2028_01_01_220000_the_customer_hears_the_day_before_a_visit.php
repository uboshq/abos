<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ৩১৭ — ভিজিটের আগের দিন গ্রাহককে একবার SMS: কোন দিনের ভিজিটের জন্য জানানো হলো। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_field_visits', 'reminded_for')) {
            Schema::table('svc_field_visits', function (Blueprint $t) {
                $t->date('reminded_for')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $t) {
            $t->dropColumn('reminded_for');
        });
    }
};
