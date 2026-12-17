<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ S6 (মালিকের OK, ১৭ ডিসেম্বর ২০২৬) ধাপ ৪ — CRM-এর টিকিট থেকে জব (পরিকল্পনার অংশ ১৪)।
 * ⓘ জব কোথা থেকে এল (`source`, যেমন "crm.ticket") আর সেখানের নম্বর (`source_ref`) — দুই দিকেই খুঁজে পাওয়া যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'source')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $t): void {
            $t->string('source', 40)->nullable()->after('intake_kind');
            $t->string('source_ref', 60)->nullable()->after('source');
            $t->index(['company_id', 'source', 'source_ref']);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'source')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $t): void {
            $t->dropIndex(['company_id', 'source', 'source_ref']);
            $t->dropColumn(['source', 'source_ref']);
        });
    }
};
