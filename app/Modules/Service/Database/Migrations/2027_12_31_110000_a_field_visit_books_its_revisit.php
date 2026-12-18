<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২৩২ — আবার যাওয়া (Salesforce FSM / Zoho FSM-এর "follow-up visit"): শেষ বা ব্যর্থ ভিজিট থেকে এক চাপে
 *   নতুন ভিজিট — একই টেকনিশিয়ান, ঠিকানা, ফোন; নতুন ভিজিট মনে রাখে কোন ভিজিটের পরে এল।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_field_visits', 'revisit_of_id')) {
            Schema::table('svc_field_visits', function (Blueprint $t) {
                $t->foreignId('revisit_of_id')->nullable()->constrained('svc_field_visits')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $t) {
            $t->dropConstrainedForeignId('revisit_of_id');
        });
    }
};
