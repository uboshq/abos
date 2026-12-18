<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৪ (১৮ ডিসেম্বর ২০২৬) — মেরামতের পরের পরীক্ষা: জমার সময়ের একই তালিকা আবার, কে আর কখন।
 * ⛔ আগে "প্রস্তুত (মেরামত হয়েছে)" কোনো পরীক্ষা ছাড়াই দেওয়া যেত।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'qc_checks')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->json('qc_checks')->nullable();
                $table->unsignedBigInteger('qc_by')->nullable();
                $table->timestamp('qc_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn(['qc_checks', 'qc_by', 'qc_at']);
        });
    }
};
