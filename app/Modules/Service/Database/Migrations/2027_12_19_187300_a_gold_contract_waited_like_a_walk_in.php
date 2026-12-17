<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৭৩ (১৯ ডিসেম্বর ২০২৬) — চুক্তির নিজের SLA (Zoho FSM-এর contract SLA, gold/silver):
 *   সাড়া দেওয়ার ঘণ্টা (জমা থেকে প্রথম ধাপ বদল) আর সারানোর ঘণ্টা (জমা থেকে প্রস্তুত) ([[JobCard::slaDue()]])।
 *   ⛔ আগে চুক্তির গ্রাহকও সাধারণ গ্রাহকের ধাপের ঘণ্টাতেই অপেক্ষা করতেন।
 */
return new class extends Migration
{
    public function up(): void
    {
        // ⓘ আটকে থাকার মোট সেকেন্ড — চুক্তির ঘড়ি জমা থেকে গোনে, তাই এটা বাদ দিতে হয় (abos-64)
        if (! Schema::hasColumn('svc_job_cards', 'held_seconds')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->unsignedInteger('held_seconds')->default(0);
            });
        }
        if (Schema::hasColumn('svc_contracts', 'sla_respond_hours')) {
            return;
        }
        Schema::table('svc_contracts', function (Blueprint $table) {
            $table->unsignedSmallInteger('sla_respond_hours')->nullable();
            $table->unsignedSmallInteger('sla_fix_hours')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'held_seconds')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->dropColumn('held_seconds');
            });
        }
        if (! Schema::hasColumn('svc_contracts', 'sla_respond_hours')) {
            return;
        }
        Schema::table('svc_contracts', function (Blueprint $table) {
            $table->dropColumn(['sla_respond_hours', 'sla_fix_hours']);
        });
    }
};
