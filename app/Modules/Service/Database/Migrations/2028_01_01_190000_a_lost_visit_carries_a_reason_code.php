<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ৩০৭ — ব্যর্থ/বাতিল ভিজিটের কারণ-কোড (লেখা কারণের পাশে), গোনার জন্য। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_field_visits', 'fail_code')) {
            Schema::table('svc_field_visits', function (Blueprint $t) {
                $t->string('fail_code', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $t) {
            $t->dropColumn('fail_code');
        });
    }
};
