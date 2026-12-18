<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২৩১ — বাড়ির ভিজিটে যাওয়া-আসার সময় আর দূরত্ব (ServiceTitan / Salesforce FSM-এর "travel time & mileage"):
 *   ভিজিট শেষে টেকনিশিয়ান লেখেন কত মিনিট পথে, কত কিলোমিটার — যাতায়াত খরচ আর পরিকল্পনার জন্য।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $t) {
            if (! Schema::hasColumn('svc_field_visits', 'travel_minutes')) {
                $t->unsignedSmallInteger('travel_minutes')->nullable();
            }
            if (! Schema::hasColumn('svc_field_visits', 'travel_km')) {
                $t->decimal('travel_km', 8, 1)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $t) {
            $t->dropColumn(['travel_minutes', 'travel_km']);
        });
    }
};
