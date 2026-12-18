<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২০৪ — সরবরাহকারীকে ফেরত দেওয়া যন্ত্রাংশের বদলি এল কবে, আর কে লিখলেন (টাকা ফেরতের দাবি ক্রয়-ফেরতের কাগজেই মেলে)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('svc_part_returns', function (Blueprint $t): void {
            if (! Schema::hasColumn('svc_part_returns', 'replacement_in_at')) {
                $t->dateTime('replacement_in_at')->nullable();
                $t->unsignedBigInteger('replacement_in_by')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('svc_part_returns', function (Blueprint $t): void {
            if (Schema::hasColumn('svc_part_returns', 'replacement_in_at')) {
                $t->dropColumn(['replacement_in_at', 'replacement_in_by']);
            }
        });
    }
};
