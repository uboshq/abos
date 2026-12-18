<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৯০ — দামের তালিকার কাজের নির্দিষ্ট সময় (flat-rate) কোটেশনের সারিতে বসার দিনে ধরে রাখা,
 *   যাতে আসল ঘড়ির সময়ের সঙ্গে তুলনা হয় ([[ServiceReports::flatRate()]]; ServiceTitan flat-rate)। তালিকা পরে বদলালেও পুরনো হিসাব বদলায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_quote_lines', 'std_minutes')) {
            return;
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->unsignedInteger('std_minutes')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_quote_lines', 'std_minutes')) {
            return;
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->dropColumn('std_minutes');
        });
    }
};
