<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৬ (১৯ ডিসেম্বর ২০২৬) — মেরামতের ওয়ারেন্টি শেষের আগে গ্রাহককে একবার মনে করানো; কবে গেল মনে রাখা।
 *   ⛔ আগে গ্রাহক জানতেন না কবে শেষ — শেষ হওয়ার পরে এসে টাকা দিতে হত।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'warranty_reminded_at')) {
            return; // ⓘ আবার চালালে ভাঙে না
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->timestamp('warranty_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'warranty_reminded_at')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn('warranty_reminded_at');
        });
    }
};
