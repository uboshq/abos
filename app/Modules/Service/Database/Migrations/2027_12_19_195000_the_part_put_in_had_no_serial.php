<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৮ — বসানো যন্ত্রাংশের সিরিয়াল আর সরবরাহকারীর ওয়ারেন্টির শেষ দিন (SAP FSM-এর installed base)।
 *   ⓘ কোন যন্ত্রে কোন সিরিয়ালের পার্ট গেল; যন্ত্র ফিরে এলে আগের কাজে দেখা যায়, আর সিরিয়াল দিয়ে কাজ খোঁজা যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_quote_lines', 'part_serial')) {
            return;
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->string('part_serial', 60)->nullable()->index('svc_quote_part_serial');
            $table->date('part_warranty_to')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_quote_lines', 'part_serial')) {
            return;
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->dropIndex('svc_quote_part_serial');
            $table->dropColumn(['part_serial', 'part_warranty_to']);
        });
    }
};
