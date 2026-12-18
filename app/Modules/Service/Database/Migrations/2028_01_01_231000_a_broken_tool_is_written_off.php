<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ৩২৫ — যন্ত্র বাদ দেওয়া (ভাঙা, হারানো, বিক্রি): কবে আর কেন; খাতায় থেকে যায়, আর ধার দেওয়া যায় না। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_tools', 'retired_on')) {
            Schema::table('svc_tools', function (Blueprint $t) {
                $t->date('retired_on')->nullable();
                $t->string('retired_reason', 200)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_tools', function (Blueprint $t) {
            $t->dropColumn(['retired_on', 'retired_reason']);
        });
    }
};
