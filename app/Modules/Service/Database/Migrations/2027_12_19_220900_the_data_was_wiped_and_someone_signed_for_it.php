<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১১৬ — ডেটা মোছার খাতা: কোন পদ্ধতিতে (NIST 800-88-এর ধাপ), কে, কবে, কী দেখে নিশ্চিত হলেন; সনদ ছাপা হয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'wipe_method')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->string('wipe_method', 20)->nullable();
                $t->dateTime('wipe_at')->nullable();
                $t->foreignId('wipe_by')->nullable()->constrained('users')->nullOnDelete();
                $t->string('wipe_note', 300)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'wipe_method')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->dropConstrainedForeignId('wipe_by');
                $t->dropColumn(['wipe_method', 'wipe_at', 'wipe_note']);
            });
        }
    }
};
