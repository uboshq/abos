<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৭ (১৮ ডিসেম্বর ২০২৬) — আমাদের মেরামতের ওয়ারেন্টিতে যন্ত্র ফেরত এলে নতুন কাজ আগের কাজের সাথে বাঁধা
 *   (ServiceTitan-এর "recall")। ⛔ আগে আবার টাকার কাজ হিসেবেই জমা হত — গ্রাহক নিজের ওয়ারেন্টির টাকা আবার দিতেন।
 * ⓘ বাঁধন নয়, কেবল সূচক — একই টেবিল, আর মোছার নিয়ম কাজের নিজের।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'rework_of_id')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->unsignedBigInteger('rework_of_id')->nullable()->index('svc_job_rework_of');
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropIndex('svc_job_rework_of');
            $table->dropColumn('rework_of_id');
        });
    }
};
