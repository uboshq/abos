<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ S5 — গ্রাহক নিজে অবস্থা দেখেন (লিংক), মতামত দেন (CSAT), আর নিতে না এলে ৩০/৬০/৯০ দিনে মনে করানো (পরিকল্পনার অংশ ৯)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t): void {
            if (! Schema::hasColumn('svc_job_cards', 'csat_score')) {
                $t->unsignedTinyInteger('csat_score')->nullable()->after('collected_by');
                $t->string('csat_note', 500)->nullable()->after('csat_score');
                $t->timestamp('csat_at')->nullable()->after('csat_note');
                $t->unsignedSmallInteger('reminded_days')->default(0)->after('csat_at');
                $t->timestamp('abandoned_at')->nullable()->after('reminded_days');
            }
        });
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t): void {
            if (Schema::hasColumn('svc_job_cards', 'csat_score')) {
                $t->dropColumn(['csat_score', 'csat_note', 'csat_at', 'reminded_days', 'abandoned_at']);
            }
        });
    }
};
