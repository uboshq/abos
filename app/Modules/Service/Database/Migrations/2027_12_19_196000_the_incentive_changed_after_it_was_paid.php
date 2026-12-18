<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৪ (abos-64 রিভিউ) — নির্দিষ্ট প্রণোদনা কোটেশনের সারিতে ধরে রাখা: দামের তালিকা পরে বদলালেও
 *   আগের মাসের (দিয়ে দেওয়া) প্রণোদনা বদলায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_quote_lines', 'commission')) {
            return;
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->decimal('commission', 18, 4)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_quote_lines', 'commission')) {
            return;
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->dropColumn('commission');
        });
    }
};
