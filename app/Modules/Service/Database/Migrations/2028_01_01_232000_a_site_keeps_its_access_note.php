<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৩২৭ — যন্ত্রের জায়গায় ঢোকার কথা (ServiceTitan-এর "location notes", Zoho FSM-এর "service address notes"): গেটের কোড, কার কাছে চাবি,
 *   কখন ঢোকা যায়, কুকুর, পার্কিং — ভিজিটের পাতায়, রিপোর্টে আর রুট-কাগজে আসে, যাতে টেকনিশিয়ান গিয়ে আটকে না যান।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_equipment', 'access_note')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->string('access_note', 300)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropColumn('access_note');
        });
    }
};
