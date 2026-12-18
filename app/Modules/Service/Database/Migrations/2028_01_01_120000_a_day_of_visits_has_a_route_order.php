<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ২৭০ — দিনের ভিজিটের পথের ক্রম (FSM-এর "route sequence"): ব্যবস্থাপক ঠিক করেন কোনটা আগে, দিনের কাগজ সেই ক্রমে। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_field_visits', 'stop_no')) {
            Schema::table('svc_field_visits', function (Blueprint $t) {
                $t->unsignedTinyInteger('stop_no')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $t) {
            $t->dropColumn('stop_no');
        });
    }
};
