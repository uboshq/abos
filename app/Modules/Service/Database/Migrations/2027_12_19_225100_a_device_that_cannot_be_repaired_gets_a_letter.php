<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫১ (১৯ ডিসেম্বর ২০২৬) — মেরামত হয় না এমন যন্ত্রের চিঠি (বিমা/অফিসের "BER — beyond economical repair"):
 *   কারণ, যন্ত্রের আনুমানিক দাম, টীকা — ছাপা চিঠিতে। ⓘ টেবিল [[JobCard]]-এর `$table` = svc_job_cards।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $table) {
            if (! Schema::hasColumn('svc_job_cards', 'ber_reason')) {
                $table->string('ber_reason', 30)->nullable();
                $table->decimal('ber_value', 18, 4)->nullable();
                $table->string('ber_note', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'ber_reason')) {
            Schema::table('svc_job_cards', fn (Blueprint $table) => $table->dropColumn(['ber_reason', 'ber_value', 'ber_note']));
        }
    }
};
