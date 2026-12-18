<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ২৭৯ — ভিজিটের পথের খরচ (টোল, পার্কিং, ভাড়া): টাকা আর কী বাবদ, যাওয়া-আসার সাথেই লেখা। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_field_visits', 'trip_expense')) {
            Schema::table('svc_field_visits', function (Blueprint $t) {
                $t->decimal('trip_expense', 14, 4)->nullable();
                $t->string('trip_expense_note', 150)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $t) {
            $t->dropColumn(['trip_expense', 'trip_expense_note']);
        });
    }
};
