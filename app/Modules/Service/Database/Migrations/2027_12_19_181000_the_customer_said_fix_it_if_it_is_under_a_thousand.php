<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৬ — জমার সময় গ্রাহকের আগাম সম্মতির সীমা ("এত টাকার মধ্যে হলে ফোন না করেই সারান"; RepairDesk/mHelpDesk-এর
 *   pre-approved limit)। ⓘ সীমার ভেতরের কোটেশন নিজে থেকেই "হ্যাঁ" পায় ([[JobWorkflow::quote()]]); বেশি হলে সাধারণ সম্মতি।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'preapproved_limit')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->decimal('preapproved_limit', 18, 4)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'preapproved_limit')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn('preapproved_limit');
        });
    }
};
